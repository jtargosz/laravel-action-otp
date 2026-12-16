<?php

namespace Jtargosz\ActionOtp\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Jtargosz\ActionOtp\Contracts\VerifiableAction;
use Jtargosz\ActionOtp\Contracts\VerifiesExternalCodes;
use Jtargosz\ActionOtp\Events\CodeFailed;
use Jtargosz\ActionOtp\Events\CodeVerified;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Jtargosz\ActionOtp\Tests\Fixtures\ConfirmLoginAction;
use Jtargosz\ActionOtp\Tests\TestCase;

class VerifyWithTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->noBrowser();
        $this->fixCode(self::CODE);
    }

    public function test_an_accepted_code_runs_the_action(): void
    {
        Event::fake([CodeVerified::class, CodeFailed::class]);
        $seen = [];

        $result = ActionOtp::to('ann@example.com')->for('delete')->verifyWith(
            new ConfirmLoginAction('deleted'),
            ' 123456 ',
            function (string $code) use (&$seen): bool {
                $seen[] = $code;

                return true;
            },
        );

        $this->assertTrue($result->ok());
        $this->assertSame('deleted', $result->payload);
        $this->assertSame(['123456'], $seen);
        Event::assertDispatched(CodeVerified::class, fn (CodeVerified $event) => $event->identifier === 'ann@example.com'
            && $event->purpose === 'delete'
            && $event->payload === 'deleted');
        Event::assertNotDispatched(CodeFailed::class);
        Notification::assertNothingSent();
    }

    public function test_a_rejected_code_counts_as_a_wrong_try(): void
    {
        Event::fake([CodeVerified::class, CodeFailed::class]);
        $action = new class implements VerifiableAction
        {
            public int $runs = 0;

            public function handle(): mixed
            {
                return ++$this->runs;
            }
        };

        $result = ActionOtp::to('ann@example.com')->for('delete')->verifyWith($action, '000000', fn (): bool => false);

        $this->assertSame(OtpStatus::Mismatch, $result->status);
        $this->assertSame(0, $action->runs);
        $this->assertSame(1, $this->tries('ann@example.com'));
        Event::assertDispatched(CodeFailed::class, fn (CodeFailed $event) => $event->purpose === 'delete');
        Event::assertNotDispatched(CodeVerified::class);
    }

    public function test_only_true_accepts_the_code(): void
    {
        $otp = ActionOtp::to('ann@example.com');

        $this->assertSame(OtpStatus::Mismatch, $otp->verifyWith(new ConfirmLoginAction, '123456', fn () => 1)->status);
        $this->assertSame(OtpStatus::Mismatch, $otp->verifyWith(new ConfirmLoginAction, '123456', fn () => 'yes')->status);
        $this->assertSame(2, $this->tries('ann@example.com'));
    }

    public function test_an_empty_code_never_reaches_the_check(): void
    {
        $called = false;

        $result = ActionOtp::to('ann@example.com')->verifyWith(new ConfirmLoginAction, '   ', function () use (&$called): bool {
            $called = true;

            return true;
        });

        $this->assertSame(OtpStatus::Mismatch, $result->status);
        $this->assertFalse($called);
    }

    public function test_app_codes_and_sent_codes_share_the_lockout(): void
    {
        $challenge = $this->sendCode('ann@example.com')->challenge;

        for ($i = 0; $i < 3; $i++) {
            ActionOtp::to('ann@example.com')->verifyWith(new ConfirmLoginAction, '000000', fn (): bool => false);
        }

        $this->assertSame(OtpStatus::Throttled, ActionOtp::to('ann@example.com')->withChallenge($challenge)->verify(self::CODE)->status);

        $called = false;
        $result = ActionOtp::to('ann@example.com')->verifyWith(new ConfirmLoginAction, '123456', function () use (&$called): bool {
            $called = true;

            return true;
        });

        $this->assertSame(OtpStatus::Throttled, $result->status);
        $this->assertFalse($called, 'A locked identifier must not reach the check.');
    }

    public function test_wrong_sent_codes_lock_the_app_check_too(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        for ($i = 0; $i < 3; $i++) {
            $otp->verify('000000');
        }

        $this->assertSame(OtpStatus::Throttled, ActionOtp::to('ann@example.com')->verifyWith(new ConfirmLoginAction, '123456', fn (): bool => true)->status);
    }

    public function test_an_accepted_code_resets_the_wrong_tries(): void
    {
        $otp = ActionOtp::to('ann@example.com');

        $otp->verifyWith(new ConfirmLoginAction, '000000', fn (): bool => false);
        $otp->verifyWith(new ConfirmLoginAction, '000001', fn (): bool => false);
        $this->assertSame(2, $this->tries('ann@example.com'));

        $this->assertTrue($otp->verifyWith(new ConfirmLoginAction, '123456', fn (): bool => true)->ok());
        $this->assertSame(0, $this->tries('ann@example.com'));
    }

    public function test_the_fake_records_the_verification(): void
    {
        $fake = ActionOtp::fake();

        ActionOtp::to('ann@example.com')->for('delete')->verifyWith(new ConfirmLoginAction('done'), '123456', fn (): bool => true);

        $fake->assertVerified(ConfirmLoginAction::class, fn ($action, $payload, string $identifier, string $purpose) => $payload === 'done'
            && $identifier === 'ann@example.com'
            && $purpose === 'delete');
        $fake->assertNothingSent();
    }

    public function test_the_container_resolves_the_contract(): void
    {
        $this->assertInstanceOf(VerifiesExternalCodes::class, app(VerifiesExternalCodes::class));
    }
}
