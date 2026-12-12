<?php

namespace Jtargosz\ActionOtp\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Jtargosz\ActionOtp\Tests\Fixtures\BrokenMailbox;
use Jtargosz\ActionOtp\Tests\Fixtures\ConfirmLoginAction;
use Jtargosz\ActionOtp\Tests\TestCase;
use LogicException;
use RuntimeException;

/**
 * The database cache store on the app connection, so cache writes join the
 * transactions of the test. Like a Filament action with databaseTransaction()
 * that rolls back when the code field fails validation.
 */
class RollbackTest extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'database');
        $app['config']->set('cache.stores.database.connection', null);
        $app['config']->set('cache.stores.database.lock_connection', null);
    }

    protected function setUp(): void
    {
        parent::setUp();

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

        $this->noBrowser();
        $this->fixCode(self::CODE);
    }

    public function test_wrong_tries_count_when_the_transaction_rolls_back(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        for ($i = 0; $i < 3; $i++) {
            DB::beginTransaction();
            $this->assertSame(OtpStatus::Mismatch, $otp->peek('000000')->status);
            DB::rollBack();
        }

        $this->assertSame(3, $this->tries('ann@example.com'));
        $this->assertSame(OtpStatus::Throttled, $otp->verify(self::CODE)->status);
    }

    public function test_wrong_tries_count_when_a_savepoint_and_its_transaction_roll_back(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        DB::beginTransaction();
        DB::beginTransaction();

        for ($i = 0; $i < 3; $i++) {
            $otp->peek('000000');
        }

        DB::rollBack();
        $this->assertSame(3, $this->tries('ann@example.com'));

        DB::rollBack();
        $this->assertSame(3, $this->tries('ann@example.com'));

        $this->assertSame(OtpStatus::Throttled, $otp->verify(self::CODE)->status);
    }

    public function test_a_committed_try_counts_once(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        DB::beginTransaction();
        DB::beginTransaction();
        $otp->peek('000000');
        DB::rollBack();
        DB::commit();

        DB::transaction(fn () => $otp->peek('000000'));

        $this->assertSame(2, $this->tries('ann@example.com'));
    }

    public function test_a_committed_nested_try_survives_a_later_rollback_at_the_same_level(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        DB::beginTransaction();
        DB::transaction(fn () => $otp->peek('000000'));
        DB::beginTransaction();
        DB::rollBack();
        DB::commit();

        $this->assertSame(1, $this->tries('ann@example.com'));
    }

    public function test_a_committed_nested_try_comes_back_when_the_outer_transaction_rolls_back(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        DB::beginTransaction();
        DB::transaction(fn () => $otp->peek('000000'));
        DB::rollBack();

        $this->assertSame(1, $this->tries('ann@example.com'));
    }

    public function test_a_try_committed_two_levels_deep_comes_back_when_the_middle_transaction_rolls_back(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        DB::beginTransaction();
        DB::beginTransaction();
        DB::transaction(fn () => $otp->peek('000000'));
        DB::rollBack();
        DB::commit();

        $this->assertSame(1, $this->tries('ann@example.com'));
    }

    public function test_a_rollback_never_runs_the_after_commit_callbacks_of_the_rolled_back_transaction(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);
        $ran = false;

        DB::beginTransaction();
        DB::afterCommit(function () use (&$ran): void {
            $ran = true;
        });
        $otp->peek('000000');
        DB::rollBack();

        $this->assertFalse($ran);
        $this->assertSame(1, $this->tries('ann@example.com'));
    }

    public function test_a_try_in_a_transaction_without_events_throws(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);
        $connection = DB::connection();
        $dispatcher = $connection->getEventDispatcher();

        $connection->unsetEventDispatcher();
        DB::beginTransaction();

        $this->expectException(LogicException::class);

        try {
            $otp->peek('000000');
        } finally {
            DB::rollBack();
            $connection->setEventDispatcher($dispatcher);
        }
    }

    public function test_a_used_code_stays_used_when_the_transaction_rolls_back(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        DB::beginTransaction();
        $this->assertTrue($otp->verify(self::CODE)->ok());
        DB::rollBack();

        $this->assertSame(OtpStatus::Empty, $otp->peek(self::CODE)->status);
        $this->assertSame(OtpStatus::Empty, $otp->verify(self::CODE)->status);
    }

    public function test_a_failed_delivery_in_a_rolled_back_transaction_leaves_no_cooldown(): void
    {
        DB::beginTransaction();

        try {
            ActionOtp::to('ann@example.com')->send(new ConfirmLoginAction, new BrokenMailbox);
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException) {
        }

        DB::rollBack();

        $this->assertSame(OtpStatus::Sent, $this->sendCode('ann@example.com')->status);
    }

    public function test_the_send_cooldown_survives_a_rollback(): void
    {
        DB::beginTransaction();
        $this->assertSame(OtpStatus::Sent, $this->sendCode('ann@example.com')->status);
        DB::rollBack();

        $this->assertSame(OtpStatus::Throttled, $this->sendCode('ann@example.com')->status);
    }
}
