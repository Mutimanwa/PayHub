<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Shared\Database\Transactions;
use App\Shared\Exceptions\InsufficientFundsException;
use Illuminate\Database\Connectors\SQLiteConnector;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\TestCase;

/**
 * Connexion SQLite de test simulant un verrou concurrent au moment du BEGIN.
 */
final class FlakyBeginSqliteConnection extends SQLiteConnection
{
    public int $beginFailuresRemaining = 0;

    public int $beginAttempts = 0;

    protected function executeBeginTransactionStatement()
    {
        $this->beginAttempts++;
        if ($this->beginFailuresRemaining > 0) {
            $this->beginFailuresRemaining--;
            throw new PDOException('SQLSTATE[HY000]: General error: 5 database is locked', 5);
        }

        parent::executeBeginTransactionStatement();
    }
}

class TransactionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.tx_flaky' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);

        DB::extend('tx_flaky', function (array $config): FlakyBeginSqliteConnection {
            /** @var \PDO $pdo */
            $pdo = (new SQLiteConnector)->connect($config);

            return new FlakyBeginSqliteConnection($pdo, (string) $config['database'], (string) ($config['prefix'] ?? ''), $config);
        });
    }

    protected function tearDown(): void
    {
        DB::purge('tx_flaky');
        parent::tearDown();
    }

    public function test_it_retries_when_begin_transaction_hits_sqlite_lock_before_callback(): void
    {
        $connection = $this->flakyConnection();
        $connection->beginFailuresRemaining = 2;

        $calls = 0;
        $result = Transactions::run(function () use (&$calls): string {
            $calls++;

            return 'committed';
        }, 5, 'tx_flaky');

        $this->assertSame('committed', $result);
        $this->assertSame(1, $calls, 'Le callback ne doit être exécuté qu après un BEGIN réussi.');
        $this->assertSame(3, $connection->beginAttempts);
    }

    public function test_it_retries_snapshot_busy_inside_body_until_another_writer_releases(): void
    {
        $connection = $this->flakyConnection();
        $connection->statement('create table tx_probe (id integer primary key, v integer)');

        $attempts = 0;
        $value = Transactions::run(function () use (&$attempts, $connection): int {
            $attempts++;

            if ($attempts < 3) {
                throw $this->sqliteBusySnapshotException();
            }

            $connection->table('tx_probe')->insert(['id' => 1, 'v' => 42]);

            return 42;
        }, 5, 'tx_flaky');

        $this->assertSame(42, $value);
        $this->assertSame(3, $attempts);
        $this->assertSame(1, $connection->table('tx_probe')->count(), 'Une seule écriture doit aboutir malgré les reprises.');
    }

    public function test_it_never_retries_non_concurrency_exceptions(): void
    {
        $this->flakyConnection();
        $attempts = 0;

        try {
            Transactions::run(function () use (&$attempts): void {
                $attempts++;
                throw new InsufficientFundsException(100, 200, 'BIF');
            }, 5, 'tx_flaky');
            $this->fail('InsufficientFundsException attendue.');
        } catch (InsufficientFundsException) {
            $this->assertSame(1, $attempts);
        }
    }

    public function test_it_propagates_error_after_exhausting_attempts_and_rolls_back(): void
    {
        $connection = $this->flakyConnection();
        $connection->statement('create table tx_rollback_probe (id integer primary key)');

        $attempts = 0;

        try {
            Transactions::run(function () use (&$attempts, $connection): void {
                $attempts++;
                $connection->table('tx_rollback_probe')->insert(['id' => $attempts]);
                throw $this->sqliteBusySnapshotException();
            }, 3, 'tx_flaky');
            $this->fail('QueryException attendue après épuisement des tentatives.');
        } catch (QueryException) {
            $this->assertSame(3, $attempts);
            $this->assertSame(0, $connection->table('tx_rollback_probe')->count(), 'Chaque tentative avortée doit être intégralement annulée.');
            $this->assertSame(0, $connection->transactionLevel());
        }
    }

    public function test_nested_deadlock_exception_is_propagated_to_root_caller_without_local_replay(): void
    {
        $connection = $this->flakyConnection();
        $innerAttempts = 0;
        $outerAttempts = 0;

        $result = Transactions::run(function () use (&$outerAttempts, &$innerAttempts): string {
            $outerAttempts++;

            try {
                return Transactions::run(function () use (&$innerAttempts, $outerAttempts): string {
                    $innerAttempts++;
                    if ($outerAttempts === 1) {
                        // Simule le comportement de ManagesTransactions en sous-transaction InnoDB :
                        // décrémente le niveau interne et lève DeadlockException vers l'appelant racine.
                        throw $this->sqliteBusySnapshotException();
                    }

                    return 'replayed-at-root';
                }, 5, 'tx_flaky');
            } catch (DeadlockException $e) {
                throw $e;
            }
        }, 5, 'tx_flaky');

        $this->assertSame('replayed-at-root', $result);
        $this->assertSame(2, $outerAttempts);
        $this->assertSame(2, $innerAttempts);
        $this->assertSame(0, $connection->transactionLevel());
    }

    private function flakyConnection(): FlakyBeginSqliteConnection
    {
        $connection = DB::connection('tx_flaky');
        $this->assertInstanceOf(FlakyBeginSqliteConnection::class, $connection);

        return $connection;
    }

    private function sqliteBusySnapshotException(): QueryException
    {
        $pdo = new PDOException('SQLSTATE[HY000]: General error: 5 database is locked', 5);
        $pdo->errorInfo = ['HY000', 5, 'database is locked'];

        return new QueryException('tx_flaky', 'update "wallets" set "balance" = "balance" - 200 where "id" = 1', [], $pdo);
    }
}
