<?php

namespace Jtargosz\ActionOtp\Tests\Feature;

use Illuminate\Cache\FailoverStore;
use Illuminate\Support\Facades\DB;
use Jtargosz\ActionOtp\Facades\ActionOtp;
use Jtargosz\ActionOtp\Support\OtpStatus;

/**
 * The failover store of the Laravel skeleton config, with the database store
 * first. While the database works every write lands there, inside the
 * transactions of the app connection.
 */
class RollbackFailoverTest extends RollbackTest
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('cache.stores.failover', ['driver' => 'failover', 'stores' => ['database', 'array']]);
        $app['config']->set('cache.default', 'failover');
    }

    protected function setUp(): void
    {
        if (! class_exists(FailoverStore::class)) {
            $this->markTestSkipped('The failover cache store needs Laravel 12 or later.');
        }

        parent::setUp();
    }

    public function test_the_failover_store_writes_to_the_database(): void
    {
        $this->sendCode('ann@example.com');

        $this->assertGreaterThan(0, DB::table('cache')->count());
    }

    public function test_a_failover_store_that_lists_another_store_first_is_left_alone(): void
    {
        config()->set('cache.stores.failover.stores', ['array', 'database']);
        app('cache')->forgetDriver('failover');

        $otp = ActionOtp::to('ann@example.com')->withChallenge($this->sendCode('ann@example.com')->challenge);

        DB::beginTransaction();
        $this->assertSame(OtpStatus::Mismatch, $otp->peek('000000')->status);
        DB::rollBack();

        // The array store never joined the transaction, so the try simply stays.
        $this->assertSame(1, $this->tries('ann@example.com'));
        $this->assertSame(0, DB::table('cache')->count());
    }
}
