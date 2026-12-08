<?php

declare(strict_types=1);

namespace App\Shared\Database;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector as ConcurrencyErrorDetectorContract;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Database\DeadlockException;
use Illuminate\Foundation\Testing\DatabaseTransactionsManager as TestingDatabaseTransactionsManager;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * Exécute une unité de travail transactionnelle avec reprise sur erreur de concurrence.
 *
 * Différences clés avec Connection::transaction($callback, $attempts) de Laravel 12 :
 *  - couvre AUSSI un échec de concurrence dans beginTransaction() (hors du try/catch interne de
 *    ManagesTransactions : ex. expiration du busy_timeout d'un BEGIN IMMEDIATE SQLite en PHP >= 8.4) ;
 *  - applique un backoff exponentiel avec jitter entre deux tentatives : sans temporisation,
 *    SQLITE_BUSY_SNAPSHOT (PHP < 8.4 où SQLite démarre en DEFERRED malgré `transaction_mode`)
 *    épuise les 5 tentatives en quelques microsecondes pendant que l'écrivain détient encore le verrou.
 *
 * Une DeadlockException remontée d'une sous-transaction (InnoDB annule toute la transaction externe)
 * n'est jamais rejouée localement : elle est propagée à l'appelant racine (niveau initial = 0).
 */
final class Transactions
{
    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function run(Closure $callback, int $attempts = 10, ?string $connectionName = null): mixed
    {
        $connection = DB::connection($connectionName);
        $maxAttempts = max(1, $attempts);
        $initialLevel = $connection->transactionLevel();
        $detector = self::detector();

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                // Une seule tentative interne : la boucle externe gère uniformément le backoff
                // pour beginTransaction(), le corps de la transaction et le commit.
                return $connection->transaction($callback, 1);
            } catch (Throwable $e) {
                if (
                    $attempt >= $maxAttempts
                    || ($initialLevel > 0 && $e instanceof DeadlockException)
                    || $connection->transactionLevel() > $initialLevel
                    || ! self::isConcurrencyError($e, $detector)
                ) {
                    throw $e;
                }

                self::backoff($attempt);
            }
        }

        throw new LogicException('Boucle transactionnelle terminée sans résultat ni exception.');
    }

    /**
     * Garantit qu'aucune transaction SQL APPLICATIVE n'est ouverte (ex. avant un appel HTTP PSP).
     *
     * Hors harnais de test : exige `transactionLevel() === 0`.
     * Sous `RefreshDatabase` / `DatabaseTransactions` : la transaction racine englobante du test
     * est ignorée (comme pour `afterCommit`), mais toute transaction ouverte par l'application
     * (`Transactions::run`, `DB::transaction`, `DB::beginTransaction`) reste strictement interdite.
     */
    public static function assertNoneOpen(string $context = 'Opération externe'): void
    {
        $container = Container::getInstance();
        $manager = $container->bound('db.transactions') ? $container->make('db.transactions') : null;

        foreach (DB::getConnections() as $name => $connection) {
            if ($manager instanceof TestingDatabaseTransactionsManager && $connection->transactionLevel() > 0) {
                $applicative = $manager->callbackApplicableTransactions()
                    ->where('connection', $connection->getName())
                    ->count();

                if ($applicative > 0) {
                    throw new LogicException(sprintf(
                        '%s interdit dans une transaction SQL ouverte (connexion « %s », %d transaction(s) applicative(s)).',
                        $context,
                        (string) $name,
                        $applicative,
                    ));
                }

                continue;
            }

            if ($connection->transactionLevel() > 0) {
                throw new LogicException(sprintf(
                    '%s interdit dans une transaction SQL ouverte (connexion « %s », niveau %d).',
                    $context,
                    (string) $name,
                    $connection->transactionLevel(),
                ));
            }
        }
    }

    private static function detector(): ConcurrencyErrorDetectorContract
    {
        $container = Container::getInstance();

        if ($container->bound(ConcurrencyErrorDetectorContract::class)) {
            $detector = $container->make(ConcurrencyErrorDetectorContract::class);
            if ($detector instanceof ConcurrencyErrorDetectorContract) {
                return $detector;
            }
        }

        return new ConcurrencyErrorDetector;
    }

    private static function isConcurrencyError(Throwable $e, ConcurrencyErrorDetectorContract $detector): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($detector->causedByConcurrencyError($current)) {
                return true;
            }
        }

        return false;
    }

    private static function backoff(int $attempt): void
    {
        // 5–15 ms, puis 10–30 ms, 20–60 ms, … plafonné à 160–480 ms (jitter anti-convoi de processus).
        $baseMicroseconds = min(160_000, 5_000 * (2 ** min($attempt - 1, 5)));
        usleep(random_int($baseMicroseconds, $baseMicroseconds * 3));
    }
}
