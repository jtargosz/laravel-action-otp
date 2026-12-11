<?php

namespace Jtargosz\ActionOtp\Support;

use Closure;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseTransactionRecord;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Support\Facades\Cache;
use LogicException;

/**
 * Cache writes that a database rollback must not undo: wrong tries, the
 * lockout, the send cooldown and a consumed code.
 *
 * The database cache store writes through a connection of the app. When that
 * connection is inside a transaction, the write joins it and a rollback takes
 * it back, for example when a form with a wrong code fails validation in a
 * Filament action that uses databaseTransaction(). RollbackWatcher then runs
 * the write again, after the rollback.
 *
 * @internal
 */
final class RollbackSafe
{
    public static function run(Closure $write): void
    {
        $write();

        $connection = self::cacheConnection();

        if ($connection === null || $connection->transactionLevel() === 0) {
            return;
        }

        $transaction = self::currentTransaction($connection);

        if ($transaction === null) {
            // The test transaction of RefreshDatabase, which never rolls back during a test.
            return;
        }

        if ($connection->getEventDispatcher() === null) {
            throw new LogicException('The cache store writes inside a database transaction, but the connection fires no transaction events, so a rollback would undo OTP attempt limits. Keep the event dispatcher on the connection or use another cache store.');
        }

        app(RollbackWatcher::class)->track($transaction, $write);
    }

    private static function cacheConnection(): ?Connection
    {
        $store = Cache::getStore();

        if (! $store instanceof DatabaseStore) {
            return null;
        }

        $connection = $store->getConnection();

        return $connection instanceof Connection ? $connection : null;
    }

    /**
     * The innermost open transaction of this connection. The testing
     * transactions manager leaves out the transaction of RefreshDatabase.
     */
    private static function currentTransaction(Connection $connection): ?DatabaseTransactionRecord
    {
        $manager = app()->bound('db.transactions') ? app('db.transactions') : null;

        if (! $manager instanceof DatabaseTransactionsManager) {
            throw new LogicException('The cache store writes inside a database transaction, but no transactions manager is bound, so a rollback would undo OTP attempt limits. Use another cache store.');
        }

        $name = $connection->getName();

        return $manager->callbackApplicableTransactions()
            ->last(static fn (DatabaseTransactionRecord $transaction): bool => $transaction->connection === $name);
    }
}
