<?php

namespace Jtargosz\ActionOtp\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\AuthenticatorApp;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Jtargosz\ActionOtp\Tests\Fixtures\ConfirmLoginAction;
use Jtargosz\ActionOtp\Tests\Fixtures\FortifyUser;
use Jtargosz\ActionOtp\Tests\TestCase;
use Laravel\Fortify\Features;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Fortify\TwoFactorAuthenticatable;
use PragmaRX\Google2FA\Google2FA;

/**
 * AuthenticatorApp::fortify() with the real Fortify provider. Skipped when
 * laravel/fortify is not installed.
 */
class AuthenticatorAppTest extends TestCase
{
    private string $secret;

    protected function setUp(): void
    {
        if (! trait_exists(TwoFactorAuthenticatable::class)) {
            $this->markTestSkipped('laravel/fortify is not installed.');
        }

        parent::setUp();

        $this->noBrowser();
        $this->secret = app(Google2FA::class)->generateSecretKey();
    }

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), FortifyServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('fortify.features', [
            Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
        ]);
    }

    public function test_the_current_app_code_runs_the_action_once(): void
    {
        $user = $this->user(confirmed: true);
        $code = app(Google2FA::class)->getCurrentOtp($this->secret);
        $check = AuthenticatorApp::fortify($user);

        $this->assertNotNull($check);

        $first = ActionOtp::to('ann@example.com')->verifyWith(new ConfirmLoginAction('done'), $code, $check);
        $again = ActionOtp::to('ann@example.com')->verifyWith(new ConfirmLoginAction('done'), $code, $check);

        $this->assertTrue($first->ok());
        $this->assertSame('done', $first->payload);
        $this->assertSame(OtpStatus::Mismatch, $again->status, 'A used app code must not work again.');
    }

    public function test_a_wrong_app_code_is_rejected(): void
    {
        $current = app(Google2FA::class)->getCurrentOtp($this->secret);
        $wrong = str_pad((string) (((int) $current + 500000) % 1000000), 6, '0', STR_PAD_LEFT);

        $check = AuthenticatorApp::fortify($this->user(confirmed: true));
        $this->assertNotNull($check);

        $result = ActionOtp::to('ann@example.com')->verifyWith(new ConfirmLoginAction, $wrong, $check);

        $this->assertSame(OtpStatus::Mismatch, $result->status);
        $this->assertSame(1, $this->tries('ann@example.com'));
    }

    public function test_no_check_without_a_confirmed_app(): void
    {
        $this->assertNull(AuthenticatorApp::fortify($this->user(confirmed: false)));
        $this->assertNull(AuthenticatorApp::fortify(new FortifyUser(['id' => 1, 'two_factor_secret' => null, 'two_factor_confirmed_at' => null])));
        $this->assertNull(AuthenticatorApp::fortify(new GenericUser(['id' => 1])));
    }

    public function test_an_unconfirmed_app_counts_when_fortify_does_not_ask_for_confirmation(): void
    {
        config()->set('fortify.features', [Features::twoFactorAuthentication(['confirm' => false])]);

        $this->assertNotNull(AuthenticatorApp::fortify($this->user(confirmed: false)));
    }

    private function user(bool $confirmed): FortifyUser
    {
        return new FortifyUser([
            'id' => 1,
            'email' => 'ann@example.com',
            'two_factor_secret' => encrypt($this->secret),
            'two_factor_confirmed_at' => $confirmed ? now() : null,
        ]);
    }
}
