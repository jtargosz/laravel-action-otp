<?php

namespace Jtargosz\ActionOtp\Tests\Feature;

use Illuminate\Cache\FailoverStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Mail\CodeMail;
use Jtargosz\ActionOtp\Tests\Fixtures\LocklessStore;
use Jtargosz\ActionOtp\Tests\Fixtures\SmsOnlyNotification;
use Jtargosz\ActionOtp\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class DoctorCommandTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $options
     * @return array{0: int, 1: string}
     */
    private function doctor(array $options = []): array
    {
        $code = Artisan::call('action-otp:doctor', $options);

        return [$code, Artisan::output()];
    }

    /**
     * Persistent stores, so nothing is left to warn about in a test run.
     */
    private function persistentSetup(): void
    {
        config()->set('cache.default', 'file');
        config()->set('session.driver', 'file');
    }

    private function useTestingDatabase(): void
    {
        config()->set('database.default', 'testing');
    }

    private function createCacheTables(): void
    {
        Schema::create('cache', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->bigInteger('expiration')->index();
        });

        Schema::create('cache_locks', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->string('owner');
            $table->bigInteger('expiration')->index();
        });
    }

    public function test_a_persistent_setup_passes_without_warnings(): void
    {
        $this->persistentSetup();

        [$code, $output] = $this->doctor();

        $this->assertSame(0, $code, $output);
        $this->assertStringNotContainsString('FAIL', $output);
        $this->assertStringNotContainsString('WARN', $output);
        $this->assertStringContainsString('Everything looks good', $output);
    }

    public function test_a_missing_app_key_fails(): void
    {
        $this->persistentSetup();
        config()->set('app.key', '');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('key:generate', $output);
    }

    public function test_the_array_cache_warns_in_tests_and_fails_in_production(): void
    {
        config()->set('session.driver', 'file');

        [$code, $output] = $this->doctor();
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('WARN', $output);
        $this->assertStringContainsString('keeps codes for one request only', $output);

        $this->app['env'] = 'production';

        [$code, $output] = $this->doctor();
        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('loses codes between requests', $output);
    }

    public function test_the_null_cache_fails(): void
    {
        $this->persistentSetup();
        config()->set('cache.stores.null', ['driver' => 'null']);
        config()->set('cache.default', 'null');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('keeps nothing', $output);
    }

    public function test_a_store_without_locks_fails(): void
    {
        $this->persistentSetup();
        Cache::extend('lockless', fn () => Cache::repository(new LocklessStore));
        config()->set('cache.stores.lockless', ['driver' => 'lockless']);
        config()->set('cache.default', 'lockless');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('has no locks', $output);
    }

    public function test_an_unknown_cache_store_fails(): void
    {
        $this->persistentSetup();
        config()->set('cache.default', 'missing');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('Could not create the cache store', $output);
    }

    public function test_the_database_store_needs_its_tables(): void
    {
        $this->persistentSetup();
        $this->useTestingDatabase();
        config()->set('cache.default', 'database');
        config()->set('cache.stores.database.connection', null);
        config()->set('cache.stores.database.lock_connection', null);

        [$code, $output] = $this->doctor();
        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('make:cache-table', $output);
        $this->assertStringContainsString('cache_locks', $output);

        $this->createCacheTables();

        [$code, $output] = $this->doctor();
        $this->assertSame(0, $code, $output);
        $this->assertStringNotContainsString('FAIL', $output);
    }

    public function test_a_failover_store_with_the_database_first_needs_its_tables(): void
    {
        if (! class_exists(FailoverStore::class)) {
            $this->markTestSkipped('The failover cache store needs Laravel 12 or later.');
        }

        $this->persistentSetup();
        $this->useTestingDatabase();
        config()->set('cache.stores.database.connection', null);
        config()->set('cache.stores.database.lock_connection', null);
        config()->set('cache.stores.failover', ['driver' => 'failover', 'stores' => ['database', 'array']]);
        config()->set('cache.default', 'failover');

        [$code, $output] = $this->doctor();
        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('make:cache-table', $output);

        $this->createCacheTables();

        [$code, $output] = $this->doctor();
        $this->assertSame(0, $code, $output);
    }

    public function test_the_array_session_warns(): void
    {
        config()->set('cache.default', 'file');

        [$code, $output] = $this->doctor();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('challenge in the session', $output);
    }

    public function test_a_mailer_that_does_not_deliver_warns_in_staging_and_fails_in_production(): void
    {
        $this->persistentSetup();
        config()->set('mail.default', 'log');

        [, $output] = $this->doctor();
        $this->assertStringNotContainsString('does not deliver', $output);

        $this->app['env'] = 'staging';

        [$code, $output] = $this->doctor();
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('does not deliver', $output);

        $this->app['env'] = 'production';

        [$code, $output] = $this->doctor();
        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('does not deliver', $output);
    }

    public function test_an_undefined_mailer_fails(): void
    {
        $this->persistentSetup();
        config()->set('mail.default', 'missing');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('mail.mailers.missing is not configured', $output);
    }

    public function test_the_array_cache_fails_outside_tests(): void
    {
        config()->set('session.driver', 'file');
        $this->app['env'] = 'local';

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('loses codes between requests', $output);
    }

    public function test_the_null_session_warns(): void
    {
        $this->persistentSetup();
        config()->set('session.driver', 'null');

        [$code, $output] = $this->doctor();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('null driver forgets it', $output);
    }

    public function test_a_queue_connection_that_cannot_be_built_fails(): void
    {
        $this->persistentSetup();
        config()->set('queue.connections.unknown', ['driver' => 'unknown']);
        config()->set('queue.default', 'unknown');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('Could not create the queue connection', $output);
    }

    public function test_a_disabled_lockout_warns(): void
    {
        $this->persistentSetup();
        config()->set('action-otp.throttle_seconds', 0);

        [$code, $output] = $this->doctor();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('throttle_seconds is 0', $output);
    }

    public function test_a_failover_store_is_probed_at_its_first_store(): void
    {
        if (! class_exists(FailoverStore::class)) {
            $this->markTestSkipped('The failover cache store needs Laravel 12 or later.');
        }

        $this->persistentSetup();
        // A file store whose directory sits below a file cannot write, so the failover would fall back to array.
        config()->set('cache.stores.broken', ['driver' => 'file', 'path' => __FILE__.'/cache', 'lock_path' => __FILE__.'/locks']);
        config()->set('cache.stores.failover', ['driver' => 'failover', 'stores' => ['broken', 'array']]);
        config()->set('cache.default', 'failover');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('Could not use the store', $output);
        $this->assertStringContainsString('fallback [array]', $output);
    }

    public function test_send_to_skips_a_notification_without_mail(): void
    {
        $this->persistentSetup();
        config()->set('action-otp.notification', SmsOnlyNotification::class);
        Notification::fake();

        [$code, $output] = $this->doctor(['--send-to' => 'ann@example.com']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('sends on [vonage], not by mail', $output);
        Notification::assertNothingSent();
    }

    public function test_the_null_queue_fails(): void
    {
        $this->persistentSetup();
        config()->set('queue.default', 'null');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('drops jobs', $output);
    }

    public function test_the_database_queue_needs_its_table_and_a_worker(): void
    {
        $this->persistentSetup();
        $this->useTestingDatabase();
        config()->set('queue.default', 'database');
        config()->set('queue.connections.database.connection', null);

        [$code, $output] = $this->doctor();
        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('make:queue-table', $output);

        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        [$code, $output] = $this->doctor();
        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('queue:work', $output);
    }

    public function test_a_wrong_notification_class_fails(): void
    {
        $this->persistentSetup();
        config()->set('action-otp.notification', \stdClass::class);

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('Illuminate\Notifications\Notification', $output);
    }

    public function test_the_magic_link_needs_the_routes(): void
    {
        $this->persistentSetup();
        config()->set('action-otp.link.enabled', true);

        [$code, $output] = $this->doctor();
        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('ActionOtp::routes()', $output);

        ActionOtp::routes();

        [$code, $output] = $this->doctor();
        $this->assertSame(0, $code, $output);
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function invalidConfig(): iterable
    {
        yield 'code_format' => ['code_format', 'emoji', 'code_format'];
        yield 'code_length' => ['code_length', 0, 'code_length'];
        yield 'code_length too long' => ['code_length', 65, 'code_length'];
        yield 'ttl_minutes' => ['ttl_minutes', 0, 'ttl_minutes'];
        yield 'max_attempts' => ['max_attempts', 0, 'max_attempts'];
        yield 'throttle_seconds' => ['throttle_seconds', -1, 'throttle_seconds'];
        yield 'send_cooldown' => ['send_cooldown', -5, 'send_cooldown'];
    }

    #[DataProvider('invalidConfig')]
    public function test_invalid_config_values_fail(string $key, mixed $value, string $expected): void
    {
        $this->persistentSetup();
        config()->set("action-otp.{$key}", $value);

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString($expected, $output);
    }

    public function test_send_to_sends_a_test_mail_without_the_queue(): void
    {
        $this->persistentSetup();

        [$code, $output] = $this->doctor(['--send-to' => 'ann@example.com']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('without the queue', $output);
        Notification::assertSentOnDemand(
            CodeMail::class,
            fn (CodeMail $mail, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'ann@example.com'
                && $mail->otp->code === '123456'
        );
    }

    public function test_send_to_rejects_an_invalid_address(): void
    {
        $this->persistentSetup();

        [$code, $output] = $this->doctor(['--send-to' => 'not-an-email']);

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('not a valid email address', $output);
        Notification::assertNothingSent();
    }
}
