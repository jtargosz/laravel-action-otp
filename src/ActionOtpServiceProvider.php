<?php

namespace Jtargosz\ActionOtp;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Jtargosz\ActionOtp\Console\DoctorCommand;
use Jtargosz\ActionOtp\Console\MakeOtpActionCommand;
use Jtargosz\ActionOtp\Contracts\GeneratesCodes;
use Jtargosz\ActionOtp\Contracts\ManagesCodes;
use Jtargosz\ActionOtp\Contracts\StoresCodes;
use Jtargosz\ActionOtp\Contracts\VerifiesExternalCodes;
use Jtargosz\ActionOtp\Contracts\VerifyResponse;
use Jtargosz\ActionOtp\Http\Middleware\RequireOtpConfirmation;
use Jtargosz\ActionOtp\Http\Responses\DefaultVerifyResponse;
use Jtargosz\ActionOtp\Services\CacheCodeVault;
use Jtargosz\ActionOtp\Services\CodeManager;
use Jtargosz\ActionOtp\Services\SecureCodeGenerator;
use Jtargosz\ActionOtp\Services\SessionChallenges;
use Jtargosz\ActionOtp\Services\Throttle;
use Jtargosz\ActionOtp\Support\RollbackWatcher;

class ActionOtpServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/action-otp.php', 'action-otp');

        $this->app->singleton(GeneratesCodes::class, SecureCodeGenerator::class);
        $this->app->singleton(StoresCodes::class, CacheCodeVault::class);
        $this->app->singleton(Throttle::class);
        $this->app->singleton(SessionChallenges::class);

        $this->app->singleton('action-otp', function ($app) {
            return new CodeManager(
                $app->make(StoresCodes::class),
                $app->make(GeneratesCodes::class),
                $app->make(Throttle::class),
                $app->make(SessionChallenges::class),
            );
        });

        $this->app->alias('action-otp', CodeManager::class);
        $this->app->alias('action-otp', ManagesCodes::class);
        $this->app->alias('action-otp', VerifiesExternalCodes::class);

        $this->app->singletonIf(VerifyResponse::class, DefaultVerifyResponse::class);

        // Scoped, so Octane and queue workers start each request or job empty.
        $this->app->scoped(RollbackWatcher::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'action-otp');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'action-otp');
        Blade::componentNamespace('Jtargosz\\ActionOtp\\View\\Components', 'action-otp');

        RateLimiter::for('action-otp', fn (Request $request) => Limit::perMinute(
            max(1, (int) config('action-otp.rate_limit', 10))
        )->by('action-otp|'.$request->ip()));

        $this->app['router']->aliasMiddleware('otp.confirm', RequireOtpConfirmation::class);

        // Rollbacks of transactions that the database cache store writes into, see RollbackSafe.
        Event::listen(TransactionRolledBack::class, [RollbackWatcher::class, 'rolledBack']);
        Event::listen(TransactionCommitting::class, [RollbackWatcher::class, 'committing']);
        Event::listen(TransactionCommitted::class, [RollbackWatcher::class, 'committed']);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/action-otp.php' => config_path('action-otp.php'),
            ], 'action-otp-config');

            $this->publishes([
                __DIR__.'/../lang' => lang_path('vendor/action-otp'),
            ], 'action-otp-lang');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/action-otp'),
            ], 'action-otp-views');

            $this->commands([MakeOtpActionCommand::class, DoctorCommand::class]);
        }
    }
}
