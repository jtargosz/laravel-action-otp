<?php

namespace Jtargosz\ActionOtp\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\OtpStatus;
use Jtargosz\ActionOtp\Tests\TestCase;

/**
 * Like RollbackTest, but inside the test transaction of DatabaseTransactions
 * (RefreshDatabase works the same way). Laravel's testing transactions
 * manager skips that wrapping transaction, so the app's own transactions
 * start one level deeper and their commit is the outermost one.
 */
class RollbackInTestTransactionTest extends TestCase
{
    use DatabaseTransactions;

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

    public function test_a_try_in_a_committed_app_transaction_counts_once(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        DB::transaction(fn () => $otp->peek('000000'));

        $this->assertSame(1, $this->tries('ann@example.com'));
    }

    public function test_tries_in_rolled_back_app_transactions_still_count(): void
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

    public function test_a_try_in_the_test_transaction_itself_counts(): void
    {
        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        $this->assertSame(OtpStatus::Mismatch, $otp->peek('000000')->status);
        $this->assertSame(1, $this->tries('ann@example.com'));
    }
}
