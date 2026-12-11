<?php

namespace Jtargosz\ActionOtp\Tests\Feature;

use Closure;
use Illuminate\Database\DatabaseTransactionRecord;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Jtargosz\ActionOtp\Support\RollbackWatcher;
use Jtargosz\ActionOtp\Tests\TestCase;
use RuntimeException;

/**
 * The handlers of RollbackWatcher, called directly with events of the default
 * connection. With the default array cache store RollbackSafe::run() only
 * calls the write, so each replay is one more call.
 */
class RollbackWatcherTest extends TestCase
{
    private int $calls = 0;

    private RollbackWatcher $watcher;

    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('database.default', 'testing');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Not the container instance, so the real transaction events of a test leave it alone.
        $this->watcher = new RollbackWatcher;
    }

    public function test_a_record_still_in_the_manager_is_kept_until_it_rolls_back(): void
    {
        DB::beginTransaction();

        $this->watcher->track($this->openRecord(), $this->write());

        $this->watcher->rolledBack(new TransactionRolledBack(DB::connection()));
        $this->watcher->committing(new TransactionCommitting(DB::connection()));
        $this->watcher->committed(new TransactionCommitted(DB::connection()));

        $this->assertSame(0, $this->calls);

        DB::rollBack();
        $this->watcher->rolledBack(new TransactionRolledBack(DB::connection()));

        $this->assertSame(1, $this->calls);
    }

    public function test_a_record_gone_from_the_manager_is_replayed_once_on_a_rollback(): void
    {
        $this->watcher->track($this->goneRecord(), $this->write());

        $this->watcher->rolledBack(new TransactionRolledBack(DB::connection()));
        $this->watcher->rolledBack(new TransactionRolledBack(DB::connection()));

        $this->assertSame(1, $this->calls);
    }

    public function test_a_record_gone_before_the_real_commit_is_replayed(): void
    {
        // Laravel 11 rolls back a deadlocked nested transaction without an event.
        $this->watcher->track($this->goneRecord(), $this->write());

        $this->watcher->committing(new TransactionCommitting(DB::connection()));

        $this->assertSame(1, $this->calls);
    }

    public function test_a_record_gone_at_a_nested_commit_is_replayed(): void
    {
        DB::beginTransaction();

        $this->watcher->track($this->goneRecord(), $this->write());
        $this->watcher->committed(new TransactionCommitted(DB::connection()));

        DB::rollBack();

        $this->assertSame(1, $this->calls);
    }

    public function test_a_record_gone_at_the_outermost_commit_is_dropped(): void
    {
        $this->watcher->track($this->goneRecord(), $this->write());

        $this->watcher->committed(new TransactionCommitted(DB::connection()));
        $this->watcher->rolledBack(new TransactionRolledBack(DB::connection()));

        $this->assertSame(0, $this->calls);
    }

    public function test_records_of_other_connections_are_left_alone(): void
    {
        $this->watcher->track(new DatabaseTransactionRecord('other', 1), $this->write());

        $this->watcher->rolledBack(new TransactionRolledBack(DB::connection()));

        $this->assertSame(0, $this->calls);
    }

    private function write(): Closure
    {
        return function (): void {
            $this->calls++;
        };
    }

    /**
     * The record of the transaction the test just opened.
     */
    private function openRecord(): DatabaseTransactionRecord
    {
        $manager = app('db.transactions');
        $record = $manager instanceof DatabaseTransactionsManager ? $manager->getPendingTransactions()->last() : null;

        return $record instanceof DatabaseTransactionRecord ? $record : throw new RuntimeException('No open transaction.');
    }

    /**
     * A record the manager does not list, like one of a rolled back transaction.
     */
    private function goneRecord(): DatabaseTransactionRecord
    {
        return new DatabaseTransactionRecord(DB::connection()->getName(), 1);
    }
}
