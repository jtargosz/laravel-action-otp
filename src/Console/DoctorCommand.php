<?php

namespace Jtargosz\ActionOtp\Console;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\NullStore;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Jtargosz\ActionOtp\Mail\CodeMail;
use Jtargosz\ActionOtp\Support\OtpMessage;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

/**
 * Finds the setups that make codes never arrive or always read as empty.
 * Exits with 1 when something is wrong, so it can run in CI or a deploy.
 */
class DoctorCommand extends Command
{
    protected $signature = 'action-otp:doctor {--send-to= : Send a test code mail to this address}';

    protected $description = 'Check the setup of laravel-action-otp';

    private int $failures = 0;

    private int $warnings = 0;

    public function handle(): int
    {
        // Artisan keeps one instance, so a second call must start from zero.
        $this->failures = 0;
        $this->warnings = 0;

        $this->newLine();

        $this->checkAppKey();
        $this->checkCache();
        $this->checkSession();

        $notification = $this->checkNotification();

        if ($notification !== null) {
            $this->checkMail($notification);
            $this->checkQueue($notification);
        }

        $this->checkLinkRoutes();
        $this->checkConfig();

        $sendTo = $this->option('send-to');

        if (is_string($sendTo) && $sendTo !== '') {
            $this->sendTestMail($sendTo, $notification);
        }

        $this->newLine();

        if ($this->failures > 0) {
            $this->components->error($this->failures.' '.Str::plural('problem', $this->failures).' found.');
        } elseif ($this->warnings > 0) {
            $this->components->warn('No problems, '.$this->warnings.' '.Str::plural('warning', $this->warnings).'.');
        } else {
            $this->components->info('Everything looks good.');
        }

        return $this->failures > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function checkAppKey(): void
    {
        if (blank(config('app.key'))) {
            $this->result('FAIL', 'APP_KEY', 'Pending records are encrypted with it. Run php artisan key:generate.');

            return;
        }

        try {
            Crypt::decryptString(Crypt::encryptString('action-otp'));
            $this->result('OK', 'APP_KEY');
        } catch (Throwable $e) {
            $this->result('FAIL', 'APP_KEY', 'The encrypter does not work: '.$e->getMessage());
        }
    }

    private function checkCache(): void
    {
        $name = (string) config('cache.default');
        $label = "Cache store [{$name}]";
        $target = $name;

        try {
            $store = Cache::store($name)->getStore();

            // Writes land in the first store of a failover store while it works.
            $config = config("cache.stores.{$name}");

            if (is_array($config) && ($config['driver'] ?? null) === 'failover') {
                $first = is_array($config['stores'] ?? null) ? reset($config['stores']) : null;

                if (! is_string($first) || $first === $name) {
                    $this->result('FAIL', $label, 'The failover store lists no other store.');

                    return;
                }

                $target = $first;
                $label = "Cache store [{$name}], first store [{$first}]";
                $store = Cache::store($first)->getStore();
            }
        } catch (Throwable $e) {
            $this->result('FAIL', $label, 'Could not create the cache store: '.$e->getMessage());

            return;
        }

        if ($store instanceof NullStore) {
            $this->result('FAIL', $label, 'The null store keeps nothing, so every code reads as empty.');

            return;
        }

        if ($store instanceof ArrayStore) {
            // Codes sent in one request and typed in the next get lost, in local too.
            $this->laravel->environment('testing')
                ? $this->result('WARN', $label, 'The array store keeps codes for one request only. Fine in tests, use file, database, redis or memcached elsewhere.')
                : $this->result('FAIL', $label, 'The array store loses codes between requests. Use file, database, redis or memcached.');

            return;
        }

        if (! $store instanceof LockProvider) {
            $this->result('FAIL', $label, 'The store has no locks, which the package needs to run each operation once. Use file, database, redis or memcached.');

            return;
        }

        if ($store instanceof DatabaseStore) {
            $missing = $this->missingCacheTables($target);

            if ($missing !== []) {
                $this->result('FAIL', $label, 'Missing tables: '.implode(', ', $missing).'. Run php artisan make:cache-table and php artisan migrate.');

                return;
            }
        }

        // The first store of a failover store directly: through the failover a
        // broken first store would fall back silently and look fine.
        $problem = $this->probe($target);

        $problem === null
            ? $this->result('OK', $label)
            : $this->result('FAIL', $label, 'Could not use the store: '.$problem);

        if ($target !== $name) {
            $this->checkFailoverFallbacks($name, $target);
        }
    }

    /**
     * A failover store moves to the next store when the first one fails. An
     * array or null store there loses every code while that lasts.
     */
    private function checkFailoverFallbacks(string $name, string $first): void
    {
        $stores = (array) config("cache.stores.{$name}.stores", []);

        foreach ($stores as $fallback) {
            if (! is_string($fallback) || $fallback === $first) {
                continue;
            }

            $driver = config("cache.stores.{$fallback}.driver");

            if (in_array($driver, ['array', 'null'], true)) {
                $this->result('WARN', "Cache store [{$name}], fallback [{$fallback}]", "When [{$first}] fails, codes go to the {$driver} store, which loses them. Codes then read as empty until [{$first}] works again.");
            }
        }
    }

    /**
     * @return list<string>
     */
    private function missingCacheTables(string $store): array
    {
        $config = (array) config("cache.stores.{$store}");
        $connection = $config['connection'] ?? null;
        $lockConnection = $config['lock_connection'] ?? $connection;

        $tables = [
            [$connection, (string) ($config['table'] ?? 'cache')],
            [$lockConnection, (string) ($config['lock_table'] ?? 'cache_locks')],
        ];

        $missing = [];

        foreach ($tables as [$name, $table]) {
            try {
                if (! Schema::connection(is_string($name) ? $name : null)->hasTable($table)) {
                    $missing[] = $table;
                }
            } catch (Throwable $e) {
                $missing[] = "{$table} ({$e->getMessage()})";
            }
        }

        return $missing;
    }

    /**
     * Writes, reads and locks a throwaway key.
     */
    private function probe(string $store): ?string
    {
        $key = 'action-otp:doctor:'.Str::random(12);

        try {
            $cache = Cache::store($store);
            $cache->put($key, 'ok', 60);
            $read = $cache->get($key);
            $cache->forget($key);

            if ($read !== 'ok') {
                return 'a value written to the store could not be read back.';
            }

            $raw = $cache->getStore();

            if ($raw instanceof LockProvider) {
                $lock = $raw->lock($key.':lock', 5);

                if (! $lock->get()) {
                    return 'could not take a lock.';
                }

                $lock->release();
            }
        } catch (Throwable $e) {
            return $e->getMessage();
        }

        return null;
    }

    private function checkSession(): void
    {
        $driver = (string) config('session.driver');
        $label = "Session driver [{$driver}]";

        in_array($driver, ['array', 'null'], true)
            ? $this->result('WARN', $label, "Browser flows keep the challenge in the session, and the {$driver} driver forgets it between requests. API clients that pass the challenge are not affected.")
            : $this->result('OK', $label);
    }

    /**
     * @return class-string<BaseNotification>|null
     */
    private function checkNotification(): ?string
    {
        $class = config('action-otp.notification');

        if (! is_string($class) || ! class_exists($class) || ! is_subclass_of($class, BaseNotification::class)) {
            $this->result('FAIL', 'Notification', 'action-otp.notification must be a class that extends Illuminate\Notifications\Notification.');

            return null;
        }

        $this->result('OK', 'Notification ['.class_basename($class).']');

        return $class;
    }

    /**
     * Only the default CodeMail reads action-otp.channels. A custom
     * notification picks its own channels.
     *
     * @param  class-string<BaseNotification>  $notification
     */
    private function checkMail(string $notification): void
    {
        if (! is_a($notification, CodeMail::class, true) || ! in_array('mail', (array) config('action-otp.channels', ['mail']), true)) {
            return;
        }

        $mailer = (string) config('mail.default');
        $label = "Mailer [{$mailer}]";

        if (! is_array(config("mail.mailers.{$mailer}"))) {
            $this->result('FAIL', $label, "mail.mailers.{$mailer} is not configured, so no code mail can be sent. Check MAIL_MAILER.");

            return;
        }

        $transport = config("mail.mailers.{$mailer}.transport");
        $transport = is_string($transport) ? $transport : $mailer;

        if (in_array($transport, ['log', 'array'], true) && ! $this->laravel->environment(['local', 'testing'])) {
            $this->result(
                $this->laravel->environment('production') ? 'FAIL' : 'WARN',
                $label,
                "The {$transport} transport does not deliver mail, so users get no codes.",
            );

            return;
        }

        $this->result('OK', $label);
    }

    /**
     * @param  class-string<BaseNotification>  $notification
     */
    private function checkQueue(string $notification): void
    {
        if (! is_subclass_of($notification, ShouldQueue::class)) {
            return;
        }

        $name = (string) config('queue.default');
        $driver = $name === 'null' ? 'null' : config("queue.connections.{$name}.driver");
        $label = "Queue [{$name}]";
        $worker = 'Code mails are queued. Keep a worker running: php artisan queue:work.';

        if (is_string($driver) && $driver !== 'null') {
            try {
                // An unknown driver, such as deferred or background on Laravel 11, fails here.
                Queue::connection($name);
            } catch (Throwable $e) {
                $this->result('FAIL', $label, 'Could not create the queue connection: '.$e->getMessage());

                return;
            }
        }

        match (true) {
            ! is_string($driver) => $this->result('FAIL', $label, 'The queue connection is not configured.'),
            $driver === 'null' => $this->result('FAIL', $label, 'The null queue drops jobs, so the queued code mail is never sent.'),
            in_array($driver, ['sync', 'deferred', 'background'], true) => $this->result('OK', $label),
            $driver === 'database' => $this->checkDatabaseQueue($name, $label, $worker),
            default => $this->result('WARN', $label, $worker),
        };
    }

    private function checkDatabaseQueue(string $name, string $label, string $worker): void
    {
        $connection = config("queue.connections.{$name}.connection");
        $table = (string) config("queue.connections.{$name}.table", 'jobs');

        try {
            $exists = Schema::connection(is_string($connection) ? $connection : null)->hasTable($table);
        } catch (Throwable $e) {
            $this->result('FAIL', $label, 'Could not check the jobs table: '.$e->getMessage());

            return;
        }

        $exists
            ? $this->result('WARN', $label, $worker)
            : $this->result('FAIL', $label, "Missing table: {$table}. Run php artisan make:queue-table and php artisan migrate.");
    }

    private function checkLinkRoutes(): void
    {
        if (! config('action-otp.link.enabled')) {
            return;
        }

        Route::has('action-otp.link')
            ? $this->result('OK', 'Magic link routes')
            : $this->result('FAIL', 'Magic link routes', 'link.enabled is on, but the routes are missing, so send() throws. Call ActionOtp::routes() in a routes file.');
    }

    private function checkConfig(): void
    {
        $problems = [];

        if (! in_array(config('action-otp.code_format'), ['numeric', 'alpha', 'alphanumeric'], true)) {
            $problems[] = 'code_format must be numeric, alpha or alphanumeric';
        }

        $this->checkInt('code_length', 1, 64, $problems);
        $this->checkInt('ttl_minutes', 1, null, $problems);
        $this->checkInt('max_attempts', 1, null, $problems);
        $this->checkInt('throttle_seconds', 0, null, $problems);
        $this->checkInt('send_cooldown', 0, null, $problems);

        if ($problems !== []) {
            $this->result('FAIL', 'Config', implode('. ', $problems).'.');

            return;
        }

        // An empty or non-numeric ACTION_OTP_THROTTLE also casts to 0.
        (int) config('action-otp.throttle_seconds') === 0
            ? $this->result('WARN', 'Config', 'throttle_seconds is 0, so wrong codes never lock the identifier and a code can be guessed. Set ACTION_OTP_THROTTLE to a number of seconds.')
            : $this->result('OK', 'Config');
    }

    /**
     * @param  list<string>  $problems
     */
    private function checkInt(string $key, int $min, ?int $max, array &$problems): void
    {
        $value = filter_var(config("action-otp.{$key}"), FILTER_VALIDATE_INT);

        if ($value === false || $value < $min || ($max !== null && $value > $max)) {
            $problems[] = $max === null ? "{$key} must be {$min} or more" : "{$key} must be between {$min} and {$max}";
        }
    }

    /**
     * @param  class-string<BaseNotification>|null  $notification
     */
    private function sendTestMail(string $address, ?string $notification): void
    {
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            $this->result('FAIL', 'Test mail', "[{$address}] is not a valid email address.");

            return;
        }

        if ($notification === null) {
            $this->result('FAIL', 'Test mail', 'Fix the notification class first.');

            return;
        }

        try {
            $minutes = max(1, (int) config('action-otp.ttl_minutes', 15));

            // Notification has no constructor, the subclass takes the message.
            /** @var class-string $class */
            $class = $notification;

            /** @var BaseNotification $instance */
            $instance = new $class(new OtpMessage('123456', Carbon::now()->addMinutes($minutes)));

            $notifiable = Notification::route('mail', $address);
            $channels = method_exists($instance, 'via') ? (array) $instance->via($notifiable) : [];

            // --send-to tests mail only. An SMS notification would send nothing here.
            if (! in_array('mail', $channels, true)) {
                $names = array_map(static fn (mixed $channel): string => is_string($channel) ? $channel : get_debug_type($channel), $channels);

                $this->result('WARN', 'Test mail', 'The notification sends on ['.implode(', ', $names).'], not by mail, so --send-to has nothing to test. Send a real code to check that channel.');

                return;
            }

            Notification::sendNow($notifiable, $instance, ['mail']);

            $this->result('OK', 'Test mail', "Sent the code 123456 to {$address} without the queue. Check the inbox.");
        } catch (Throwable $e) {
            $this->result('FAIL', 'Test mail', 'Sending failed: '.$e->getMessage());
        }
    }

    private function result(string $status, string $label, ?string $detail = null): void
    {
        if ($status === 'FAIL') {
            $this->failures++;
        } elseif ($status === 'WARN') {
            $this->warnings++;
        }

        $color = match ($status) {
            'FAIL' => 'red',
            'WARN' => 'yellow',
            default => 'green',
        };

        $this->components->twoColumnDetail($label, "<fg={$color};options=bold>{$status}</>");

        if ($detail !== null) {
            $this->line('    <fg=gray>'.OutputFormatter::escape($detail).'</>');
        }
    }
}
