<?php

namespace Jtargosz\ActionOtp\Support;

use Closure;
use Illuminate\Database\DatabaseTransactionRecord;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\Events\TransactionRolledBack;

/**
 * Runs the writes of RollbackSafe again when the transaction they ran in rolls
 * back. Laravel's rollback callbacks are not used: Laravel 11 has none,
 * Laravel 12 and 13.0 to 13.20 drop them when a nested transaction commits,
 * and they run while the transactions manager still lists the rolled back
 * transaction. A write that opens its own transaction, like the increment of
 * the database cache store, then made Laravel run the after-commit callbacks
 * of the rolled back transaction.
 *
 * The transactions manager lists every open and committed transaction. A
 * rollback unlists the transaction and its committed children, a nested
 * commit only moves the transaction to the committed list, and the outermost
 * commit unlists the committed transactions of the connection. So a write
 * whose transaction is no longer listed is run again, unless the outermost
 * commit just saved it.
 *
 * The manager is updated before each event, so the check runs on the
 * transaction events of the connection.
 *
 * @internal
 */
final class RollbackWatcher
{
    /**
     * @var list<array{transaction: DatabaseTransactionRecord, write: Closure}>
     */
    private array $writes = [];

    public function track(DatabaseTransactionRecord $transaction, Closure $write): void
    {
        $this->writes[] = ['transaction' => $transaction, 'write' => $write];
    }

    public function rolledBack(TransactionRolledBack $event): void
    {
        $this->replay($this->takeGone($event->connectionName));
    }

    /**
     * Before the real commit every open transaction is still listed. A missing
     * one was rolled back without an event, which Laravel does for a deadlock
     * in a nested transaction.
     */
    public function committing(TransactionCommitting $event): void
    {
        $this->replay($this->takeGone($event->connectionName));
    }

    public function committed(TransactionCommitted $event): void
    {
        $gone = $this->takeGone($event->connectionName);
        $level = $event->connection->transactionLevel();
        $manager = self::manager();

        // The outermost commit saved the writes of the transactions it unlisted.
        if ($level === 0 || ($manager !== null && $manager->afterCommitCallbacksShouldBeExecuted($level))) {
            return;
        }

        // A nested commit unlists nothing, so a missing transaction was rolled back without an event.
        $this->replay($gone);
    }

    /**
     * Removes and returns the writes of this connection whose transaction the
     * manager no longer lists. Records are compared by identity.
     *
     * @return list<Closure>
     */
    private function takeGone(string $connection): array
    {
        // The listeners run for every transaction of the app, mostly with nothing to do.
        if ($this->writes === []) {
            return [];
        }

        $manager = self::manager();

        if ($manager === null) {
            return [];
        }

        $listed = $manager->getPendingTransactions()->merge($manager->getCommittedTransactions());
        $kept = [];
        $gone = [];

        foreach ($this->writes as $entry) {
            $transaction = $entry['transaction'];

            if ($transaction->connection !== $connection
                || $listed->contains(static fn (DatabaseTransactionRecord $record): bool => $record === $transaction)) {
                $kept[] = $entry;
            } else {
                $gone[] = $entry['write'];
            }
        }

        $this->writes = $kept;

        return $gone;
    }

    /**
     * Each write runs again in the transaction that is open now, if any, and
     * RollbackSafe tracks it there. The writes left the list first, so the
     * events of the writes themselves never see them twice.
     *
     * @param  list<Closure>  $writes
     */
    private function replay(array $writes): void
    {
        foreach ($writes as $write) {
            RollbackSafe::run($write);
        }
    }

    private static function manager(): ?DatabaseTransactionsManager
    {
        $manager = app()->bound('db.transactions') ? app('db.transactions') : null;

        return $manager instanceof DatabaseTransactionsManager ? $manager : null;
    }
}
