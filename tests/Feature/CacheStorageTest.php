<?php

namespace Jtargosz\ActionOtp\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\Keys;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Jtargosz\ActionOtp\Tests\Fixtures\SecretHoldingAction;
use Jtargosz\ActionOtp\Tests\TestCase;

/**
 * A serializing cache store set up like the laravel/laravel 13.x skeleton,
 * which unserializes no object at all.
 */
class CacheStorageTest extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $directory = sys_get_temp_dir().'/action-otp-'.bin2hex(random_bytes(6));

        $app['config']->set('cache.default', 'file');
        $app['config']->set('cache.stores.file.path', $directory.'/data');
        $app['config']->set('cache.stores.file.lock_path', $directory.'/locks');
        $app['config']->set('cache.serializable_classes', false);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->noBrowser();
        $this->fixCode(self::CODE);
    }

    protected function tearDown(): void
    {
        Cache::flush();

        parent::tearDown();
    }

    public function test_codes_work_when_the_cache_allows_no_classes(): void
    {
        $send = $this->sendCode('ann@example.com', new SecretHoldingAction('payload'));
        $otp = ActionOtp::to('ann@example.com')->withChallenge($send->challenge);

        $this->assertSame(OtpStatus::Matched, $otp->peek(self::CODE)->status);

        $result = $otp->verify(self::CODE);

        $this->assertTrue($result->ok());
        $this->assertSame('payload', $result->payload);
    }

    public function test_the_cache_holds_neither_the_code_nor_the_action(): void
    {
        $send = $this->sendCode('ann@example.com', new SecretHoldingAction);

        $stored = Cache::get(Keys::record(Keys::hash('ann@example.com'), Keys::hash((string) $send->challenge)));

        $this->assertIsString($stored);
        $this->assertStringNotContainsString(self::CODE, $stored);
        $this->assertStringNotContainsString('top-secret-value', $stored);
        $this->assertStringNotContainsString('ann@example.com', $stored);
    }

    public function test_a_tampered_record_fails_closed(): void
    {
        $send = $this->sendCode('ann@example.com');
        $key = Keys::record(Keys::hash('ann@example.com'), Keys::hash((string) $send->challenge));

        Cache::put($key, 'x'.Cache::get($key), 60);

        $otp = ActionOtp::to('ann@example.com')->withChallenge($send->challenge);

        $this->assertSame(OtpStatus::Empty, $otp->verify(self::CODE)->status);
        $this->assertSame(0, $this->tries('ann@example.com'));
    }

    public function test_a_record_from_a_rotated_key_fails_closed(): void
    {
        $send = $this->sendCode('ann@example.com');

        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        $otp = ActionOtp::to('ann@example.com')->withChallenge($send->challenge);

        $this->assertSame(OtpStatus::Empty, $otp->verify(self::CODE)->status);
    }
}
