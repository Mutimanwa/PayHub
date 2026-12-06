<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\LedgerAccount;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Domain\Wallet\Services\WalletService;
use App\Domain\Webhook\Services\WebhookService;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Exceptions\InsufficientFundsException;
use App\Shared\Exceptions\UnbalancedLedgerException;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class WalletLedgerConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_bif_payment_settlement_writes_exact_double_entry_and_wallet_balances(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $payment = app(PaymentEngineService::class)->createPayment([
            'company_id' => $company->id,
            'amount' => 10_000,
            'currency' => 'BIF',
        ]);

        $this->assertSame(250, $payment->fee);
        $this->assertSame(9_750, $payment->net_amount);

        $confirmed = app(PaymentEngineService::class)->confirmPayment($payment, [
            'provider_transaction_id' => 'txn_bif_10000',
        ]);

        $this->assertSame(PaymentStatus::SUCCESS, $confirmed->status);

        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->sole();
        $this->assertSame(9_750, (int) $wallet->balance);
        $this->assertSame(9_750, (int) $wallet->ledger_balance);
        $this->assertSame(0, (int) $wallet->frozen_amount);

        $ledger = app(LedgerService::class);
        $clearingCode = LedgerService::pspClearingCode((int) $payment->provider_id);

        // Débit psp_clearing = 10 000 ; Crédit merchant_available = 9 750 ; Crédit gateway_fees_revenue = 250.
        $this->assertSame(10_000, $ledger->getAccountBalanceMinor((int) $company->id, $clearingCode, 'BIF'));
        $this->assertSame(9_750, $ledger->getAccountBalanceMinor((int) $company->id, LedgerService::merchantAvailableCode((int) $wallet->id), 'BIF'));
        $this->assertSame(250, $ledger->getAccountBalanceMinor((int) $company->id, LedgerService::GATEWAY_FEES_REVENUE, 'BIF'));

        $settlementUuid = LedgerService::deterministicUuid('payment:'.$payment->id.':settlement');
        $ledger->assertTransactionBalanced($settlementUuid, 'BIF');

        $entries = LedgerEntry::withoutTenancy()->where('transaction_uuid', $settlementUuid)->get();
        $this->assertCount(3, $entries);
        $this->assertSame(10_000, (int) $entries->sum('debit_minor'));
        $this->assertSame(10_000, (int) $entries->sum('credit_minor'));

        $balance = $ledger->getLedgerBalance($company, 'BIF');
        $this->assertSame(9_750, $balance['balance']);
        $this->assertSame(9_750, $balance['currencies']['BIF']['merchant_available']);
        $this->assertSame(250, $balance['currencies']['BIF']['gateway_fees_revenue']);
        $this->assertSame(3, $balance['entries_count']);
    }

    public function test_payment_succeeded_webhook_sent_three_times_credits_wallet_exactly_once(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $payment = app(PaymentEngineService::class)->createPayment([
            'company_id' => $company->id,
            'amount' => 10_000,
            'currency' => 'BIF',
        ]);

        $webhooks = app(WebhookService::class);

        // 3 livraisons distinctes du PSP (external_event_id différents, ex. retries réseau) pour la MÊME transaction.
        foreach ([1, 2, 3] as $attempt) {
            $webhooks->processProviderWebhook([
                'company_id' => $company->id,
                'provider_id' => $payment->provider_id,
                'payment_id' => $payment->id,
                'external_event_id' => 'evt_retry_'.$attempt,
                'event' => 'payment.succeeded',
                'payload' => ['transaction_id' => 'txn_unique_42'],
                'status' => 'received',
            ]);
        }

        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->sole();
        $this->assertSame(9_750, (int) $wallet->balance);
        $this->assertSame(9_750, (int) $wallet->ledger_balance);

        // 1 seul mouvement wallet de crédit et 1 seule écriture comptable de règlement (3 lignes).
        $this->assertSame(1, WalletTransaction::withoutTenancy()->where('wallet_id', $wallet->id)->count());
        $this->assertSame(3, LedgerEntry::withoutTenancy()->where('company_id', $company->id)->count());

        $totals = DB::table('ledger_entries')
            ->selectRaw('COALESCE(SUM(debit_minor), 0) as d, COALESCE(SUM(credit_minor), 0) as c')
            ->first();
        $this->assertSame(10_000, (int) $totals->d);
        $this->assertSame(10_000, (int) $totals->c);
    }

    public function test_confirm_payment_with_different_provider_transaction_id_conflicts_409_without_double_credit(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $engine = app(PaymentEngineService::class);
        $payment = $engine->createPayment(['company_id' => $company->id, 'amount' => 10_000, 'currency' => 'BIF']);

        $engine->confirmPayment($payment, ['provider_transaction_id' => 'txn_original']);

        try {
            $engine->confirmPayment($payment, ['provider_transaction_id' => 'txn_attacker_duplicate']);
            $this->fail('Un conflit 409 était attendu pour un provider_transaction_id différent.');
        } catch (ConflictHttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->sole();
        $this->assertSame(9_750, (int) $wallet->balance);
        $this->assertSame(1, WalletTransaction::withoutTenancy()->count());
    }

    public function test_late_failure_webhook_after_success_is_ignored_and_never_reverses_settlement(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $payment = app(PaymentEngineService::class)->createPayment(['company_id' => $company->id, 'amount' => 10_000, 'currency' => 'BIF']);
        $webhooks = app(WebhookService::class);

        $webhooks->processProviderWebhook([
            'company_id' => $company->id, 'provider_id' => $payment->provider_id, 'payment_id' => $payment->id,
            'external_event_id' => 'evt_ok', 'event' => 'payment.succeeded',
            'payload' => ['transaction_id' => 'txn_1'], 'status' => 'received',
        ]);

        $webhooks->processProviderWebhook([
            'company_id' => $company->id, 'provider_id' => $payment->provider_id, 'payment_id' => $payment->id,
            'external_event_id' => 'evt_late_fail', 'event' => 'payment.failed',
            'payload' => ['error_message' => 'Timeout tardif PSP'], 'status' => 'received',
        ]);

        $this->assertSame(PaymentStatus::SUCCESS, $payment->fresh()->status);
        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->sole();
        $this->assertSame(9_750, (int) $wallet->balance);
    }

    public function test_debit_rejects_insufficient_funds_and_never_touches_frozen_amount(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $wallets = app(WalletService::class);

        $wallets->creditWallet($company, 1_000, 'BIF', null, 'Init', 'funding', 'init-1', 'credit');
        $wallets->freezeAmount($company, 800, 'BIF', 'hold', 'hold-1', 'Gel de garantie');

        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->sole();
        $this->assertSame(1_000, (int) $wallet->balance);
        $this->assertSame(800, (int) $wallet->frozen_amount);
        $this->assertSame(200, $wallet->getAvailableBalance());
        // Solde comptable disponible = balance - frozen = 200.
        $this->assertSame(200, (int) $wallet->ledger_balance);

        // 300 > 200 disponibles (bien que balance = 1 000) → refusé, zéro effet de bord.
        $movementsBefore = WalletTransaction::withoutTenancy()->count();
        $entriesBefore = LedgerEntry::withoutTenancy()->count();

        try {
            $wallets->debitWallet($company, 300, 'BIF', null, 'Trop', 'debit', 'too-much', 'debit');
            $this->fail('InsufficientFundsException attendue.');
        } catch (InsufficientFundsException $e) {
            $this->assertSame(200, $e->availableMinor);
            $this->assertSame(300, $e->requestedMinor);
        }

        $this->assertSame($movementsBefore, WalletTransaction::withoutTenancy()->count());
        $this->assertSame($entriesBefore, LedgerEntry::withoutTenancy()->count());
        $this->assertSame(1_000, (int) $wallet->fresh()->balance);

        // 200 disponibles → autorisé.
        $wallets->debitWallet($company, 200, 'BIF', null, 'OK', 'debit', 'ok-200', 'debit');
        $wallet->refresh();
        $this->assertSame(800, (int) $wallet->balance);
        $this->assertSame(800, (int) $wallet->frozen_amount);
        $this->assertSame(0, $wallet->getAvailableBalance());
        $this->assertSame(0, (int) $wallet->ledger_balance);
    }

    public function test_unbalanced_ledger_transaction_rolls_back_wallet_accounts_and_entries_completely(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $ledger = app(LedgerService::class);

        try {
            $ledger->postTransaction((int) $company->id, 'BIF', [
                ['account' => LedgerService::pspClearingCode(null), 'debit' => 1_000],
                ['account' => LedgerService::GATEWAY_FEES_REVENUE, 'credit' => 900],
            ]);
            $this->fail('UnbalancedLedgerException attendue.');
        } catch (UnbalancedLedgerException) {
            // attendu
        }

        $this->assertSame(0, LedgerAccount::withoutTenancy()->count());
        $this->assertSame(0, LedgerEntry::withoutTenancy()->count());

        // Un crédit wallet dont l'écriture comptable échoue doit annuler AUSSI le solde et le mouvement wallet.
        $failingLedger = \Mockery::mock(LedgerService::class)->makePartial();
        $failingLedger->shouldReceive('postTransaction')
            ->once()
            ->andThrow(new UnbalancedLedgerException('Panne comptable simulée avant commit'));
        $this->app->instance(LedgerService::class, $failingLedger);

        try {
            app(WalletService::class)->creditWallet($company, 5_000, 'BIF', null, 'Init', 'funding', 'fail-1', 'credit');
            $this->fail('UnbalancedLedgerException attendue pendant creditWallet.');
        } catch (UnbalancedLedgerException) {
            // attendu
        }

        $this->assertSame(0, WalletTransaction::withoutTenancy()->count());
        $this->assertSame(0, LedgerEntry::withoutTenancy()->count());
        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->first();
        if ($wallet !== null) {
            $this->assertSame(0, (int) $wallet->balance);
            $this->assertSame(0, (int) $wallet->ledger_balance);
        }
    }

    public function test_sql_level_balance_guard_detects_tampered_unbalanced_transaction(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $ledger = app(LedgerService::class);
        $account = $ledger->resolveAccount((int) $company->id, LedgerService::GATEWAY_FEES_REVENUE, 'BIF');
        $uuid = '11111111-2222-4333-8444-555555555555';

        // Insertion directe SQL contournant le service (simule une corruption / bug externe).
        DB::table('ledger_entries')->insert([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'account_id' => $account->id,
            'transaction_uuid' => $uuid,
            'currency' => 'BIF',
            'debit_minor' => 100,
            'credit_minor' => 0,
            'status' => 'posted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(UnbalancedLedgerException::class);
        $ledger->assertTransactionBalanced($uuid, 'BIF');
    }

    public function test_reversal_is_immutable_balanced_and_restores_account_balances_to_zero(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $ledger = app(LedgerService::class);
        $posted = $ledger->postTransaction((int) $company->id, 'BIF', [
            ['account' => LedgerService::PLATFORM_SUSPENSE, 'debit' => 500],
            ['account' => LedgerService::GATEWAY_FEES_REVENUE, 'credit' => 500],
        ]);

        $firstEntry = $posted['entries']->first();
        $reversal = $ledger->reverseTransaction($firstEntry, 'Erreur de saisie');
        $this->assertFalse($reversal['replayed']);
        $this->assertNotSame($posted['transaction_uuid'], $reversal['transaction_uuid']);

        // Les écritures originales restent « posted » et intactes ; le solde net redevient 0.
        $this->assertSame(0, $ledger->getAccountBalanceMinor((int) $company->id, LedgerService::PLATFORM_SUSPENSE, 'BIF'));
        $this->assertSame(0, $ledger->getAccountBalanceMinor((int) $company->id, LedgerService::GATEWAY_FEES_REVENUE, 'BIF'));
        $this->assertSame(4, LedgerEntry::withoutTenancy()->where('status', 'posted')->count());

        // Rejeu de la contre-passation → idempotent (toujours 4 lignes, pas de double annulation).
        $again = $ledger->reverseTransaction($firstEntry, 'Erreur de saisie');
        $this->assertTrue($again['replayed']);
        $this->assertSame(4, LedgerEntry::withoutTenancy()->count());
    }

    public function test_database_check_constraints_forbid_negative_balance_and_frozen_above_balance(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $wallet = app(WalletService::class)->creditWallet($company, 1_000, 'BIF', null, 'Init', 'funding', 'init-1', 'credit');

        foreach ([['balance' => -1], ['frozen_amount' => -5], ['frozen_amount' => 1_001]] as $invalid) {
            try {
                DB::table('wallets')->where('id', $wallet->id)->update($invalid);
                $this->fail('La contrainte CHECK aurait dû rejeter '.json_encode($invalid));
            } catch (QueryException) {
                $this->assertSame(1_000, (int) DB::table('wallets')->where('id', $wallet->id)->value('balance'));
            }
        }

        // Contrainte CHECK XOR sur ledger_entries (débit ET crédit positifs interdits ; ligne 0/0 interdite).
        $accountId = (int) DB::table('ledger_accounts')->where('company_id', $company->id)->value('id');
        foreach ([['debit_minor' => 100, 'credit_minor' => 100], ['debit_minor' => 0, 'credit_minor' => 0], ['debit_minor' => -10, 'credit_minor' => 0]] as $badSides) {
            try {
                DB::table('ledger_entries')->insert($badSides + [
                    'uuid' => (string) Str::uuid(),
                    'company_id' => $company->id,
                    'transaction_uuid' => (string) Str::uuid(),
                    'account_id' => $accountId,
                    'currency' => 'BIF',
                    'status' => 'posted',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->fail('La contrainte CHECK XOR de ledger_entries aurait dû rejeter '.json_encode($badSides));
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_http_payment_rejects_float_amounts_including_100_0_and_strings(): void
    {
        (new RolePermissionSeeder)->run();
        $company = Company::factory()->create();
        $owner = $this->makeTenantUser($company, 'merchant_owner');
        $token = $owner->createToken('m2')->plainTextToken;

        foreach ([100.50, '100.00', '1e3', 0, -5] as $invalidAmount) {
            $this->withHeaders(['Authorization' => 'Bearer '.$token])
                ->postJson('/api/v1/payments', ['amount' => $invalidAmount, 'currency' => 'EUR'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['amount']);
        }

        // Vrai flottant JSON « 100.0 » sur le fil (json_encode(100.0) enverrait « 100 » sans PRESERVE_ZERO_FRACTION).
        $server = $this->transformHeadersToServerVars([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ]);
        $this->call('POST', '/api/v1/payments', [], [], [], $server, '{"amount":100.0,"currency":"EUR"}')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/v1/payments', ['amount' => 10_000, 'currency' => 'eur'], ['Idempotency-Key' => 'hdr-key', 'X-Ignore' => '1'])
            ->assertCreated()
            ->assertJsonPath('data.amount', 10_000)
            ->assertJsonPath('data.currency', 'EUR');

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => 'body-mismatch'])
            ->postJson('/api/v1/payments', ['amount' => 10_000, 'currency' => 'EUR', 'idempotency_key' => 'other'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);
    }

    public function test_idempotency_race_between_pre_read_and_insert_returns_existing_payment_without_error(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $payload = ['company_id' => $company->id, 'amount' => 5_000, 'currency' => 'BIF', 'idempotency_key' => 'race-key-1'];

        $engine = app(PaymentEngineService::class);
        $first = $engine->createPaymentResult($payload);
        $this->assertFalse($first['replayed']);

        // Même clé + même payload (ordre des clés différent) → replayed = true, même ID.
        $replayed = $engine->createPaymentResult(['currency' => 'BIF', 'amount' => '5000', 'idempotency_key' => 'race-key-1', 'company_id' => $company->id]);
        $this->assertTrue($replayed['replayed']);
        $this->assertSame($first['payment']->id, $replayed['payment']->id);
        $this->assertSame(1, Payment::withoutTenancy()->where('company_id', $company->id)->count());
    }

    public function test_interleaved_connections_on_shared_sqlite_file_never_lose_updates_or_go_negative(): void
    {
        $this->withSharedSqliteDatabase(function (string $file): void {
            $company = Company::factory()->create(['default_currency' => 'BIF']);
            $wallets = app(WalletService::class);
            $wallet = $wallets->creditWallet($company, 1_000, 'BIF', null, 'Init', 'funding', 'init-1', 'credit');

            // Connexion concurrente A sur le MÊME fichier SQLite : lit 1 000 (snapshot) sans écrire.
            config(['database.connections.m2_reader' => [
                'driver' => 'sqlite',
                'database' => $file,
                'prefix' => '',
                'foreign_key_constraints' => true,
                'busy_timeout' => 200,
                'journal_mode' => 'WAL',
                'synchronous' => 'NORMAL',
                'transaction_mode' => 'DEFERRED',
            ]]);

            $reader = DB::connection('m2_reader');
            $reader->beginTransaction();
            $staleBalance = (int) $reader->table('wallets')->where('id', $wallet->id)->value('balance');
            $this->assertSame(1_000, $staleBalance);

            // Connexion B (principale) débite 800 et COMMIT pendant que A tient encore son snapshot à 1 000.
            $wallets->debitWallet($company, 800, 'BIF', null, 'Débit B', 'debit', 'b-800', 'debit');
            $this->assertSame(200, (int) $wallet->fresh()->balance);

            // A tente d'écrire depuis son snapshot périmé : SQLite WAL refuse l'écriture sur snapshot obsolète.
            $staleWriteRejected = false;
            try {
                $reader->table('wallets')->where('id', $wallet->id)->decrement('balance', 800);
            } catch (QueryException) {
                $staleWriteRejected = true;
            } finally {
                $reader->rollBack();
            }
            $this->assertTrue($staleWriteRejected, 'SQLite WAL doit rejeter toute écriture basée sur un snapshot périmé.');

            // Et même SANS verrou FOR UPDATE, la garde CAS SQL empêche tout débit de 800 sur un solde de 200.
            $casRows = Wallet::withoutTenancy()
                ->whereKey($wallet->id)
                ->where('balance', '>=', 800)
                ->whereRaw('(balance - frozen_amount) >= ?', [800])
                ->decrement('balance', 800);
            $this->assertSame(0, $casRows);

            // Via le service : 6e débit de 200 OK (solde 200 → 0), 7e débit refusé proprement.
            $wallets->debitWallet($company, 200, 'BIF', null, 'Débit C', 'debit', 'c-200', 'debit');

            $this->expectException(InsufficientFundsException::class);
            try {
                $wallets->debitWallet($company, 1, 'BIF', null, 'Débit D', 'debit', 'd-1', 'debit');
            } finally {
                $this->assertSame(0, (int) $wallet->fresh()->balance);
                $this->assertSame(0, (int) $wallet->fresh()->ledger_balance);
                $this->assertSame(2, WalletTransaction::withoutTenancy()->where('type', 'debit')->count());
                app(LedgerService::class)->assertTransactionBalanced(LedgerService::deterministicUuid('debit:b-800:debit'), 'BIF');
                app(LedgerService::class)->assertTransactionBalanced(LedgerService::deterministicUuid('debit:c-200:debit'), 'BIF');
            }
        });
    }

    public function test_native_parallel_processes_competing_for_1000_bif_and_same_idempotency_key(): void
    {
        if (PHP_OS_FAMILY === 'Unknown' || str_contains(PHP_BINARY, 'php-wasm') || ! function_exists('proc_open')) {
            $this->markTestSkipped('Parallélisme OS natif requis (exécuté sur les runners CI PHP natifs ; WASM utilise le test inter-connexions ci-dessus).');
        }

        $this->withSharedSqliteDatabase(function (string $file): void {
            $company = Company::factory()->create(['default_currency' => 'BIF']);
            $wallets = app(WalletService::class);
            $wallet = $wallets->creditWallet($company, 1_000, 'BIF', null, 'Init', 'funding', 'init-1', 'credit');

            $barrierDir = sys_get_temp_dir().'/payhub_barrier_'.bin2hex(random_bytes(6));
            mkdir($barrierDir, 0700, true);

            $workerScript = $barrierDir.'/worker.php';
            file_put_contents($workerScript, $this->nativeWorkerCode());

            try {
                // --- Phase 1 : 8 débits concurrents de 200 BIF sur un solde de 1 000 BIF ---
                $results = $this->runNativeWorkers($workerScript, $barrierDir, $file, [
                    'PAYHUB_COMPANY_ID' => (string) $company->id,
                    'PAYHUB_MODE' => 'debit',
                ], 8);

                $this->assertSame(5, count(array_keys($results, 'ok', true)), 'Résultats workers débit: '.json_encode($results));
                $this->assertSame(3, count(array_keys($results, 'insufficient', true)), 'Résultats workers débit: '.json_encode($results));
                $this->assertSame(0, (int) $wallet->fresh()->balance);
                $this->assertSame(0, (int) $wallet->fresh()->ledger_balance);
                $this->assertSame(5, WalletTransaction::withoutTenancy()->where('type', 'debit')->count());

                // --- Phase 2 : 8 créations concurrentes avec la MÊME clé d'idempotence ---
                $barrierDir2 = $barrierDir.'_idem';
                mkdir($barrierDir2, 0700, true);
                $idemResults = $this->runNativeWorkers($workerScript, $barrierDir2, $file, [
                    'PAYHUB_COMPANY_ID' => (string) $company->id,
                    'PAYHUB_MODE' => 'idempotency',
                ], 8);

                $createdCount = count(array_keys($idemResults, 'created', true));
                $this->assertSame(1, $createdCount, 'Un seul INSERT doit gagner : '.json_encode($idemResults));
                $this->assertSame(8, $createdCount + count(array_keys($idemResults, 'replayed', true)), json_encode($idemResults));
                $this->assertSame(1, Payment::withoutTenancy()->where('idempotency_key', 'parallel-order-1')->count());
            } finally {
                DB::purge('m2_reader');
            }
        });
    }

    // ==================== Helpers ====================

    private function makeTenantUser(Company $company, string $roleName): User
    {
        $role = Role::where('name', $roleName)->firstOrFail();
        $user = User::factory()->create(['company_id' => $company->id, 'role_id' => null]);
        CompanyUser::where('company_id', $company->id)->where('user_id', $user->id)->delete();
        CompanyUser::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'joined_at' => now(),
        ]);

        return $user;
    }

    /**
     * Exécute le callback sur un fichier SQLite temporaire partagé (plusieurs connexions/processus),
     * puis restaure systématiquement la connexion par défaut attendue par RefreshDatabase.
     */
    private function withSharedSqliteDatabase(callable $callback): void
    {
        $file = tempnam(sys_get_temp_dir(), 'payhub_m2_');
        $originalDefault = config('database.default');
        $originalSqliteDatabase = config('database.connections.sqlite.database');

        config(['database.connections.m2_shared' => [
            'driver' => 'sqlite',
            'database' => $file,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5_000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'IMMEDIATE',
        ]]);

        try {
            Artisan::call('migrate', ['--database' => 'm2_shared', '--force' => true]);
            config(['database.default' => 'm2_shared']);
            DB::setDefaultConnection('m2_shared');

            $callback($file);
        } finally {
            config(['database.default' => $originalDefault]);
            DB::setDefaultConnection((string) $originalDefault);
            if ($originalDefault === 'sqlite' && $originalSqliteDatabase !== null) {
                config(['database.connections.sqlite.database' => $originalSqliteDatabase]);
            }
            DB::purge('m2_shared');
            DB::purge('m2_reader');
            foreach ([$file, $file.'-wal', $file.'-shm'] as $path) {
                if (is_string($path) && file_exists($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $extraEnv
     * @return array<int, string>
     */
    private function runNativeWorkers(string $script, string $barrierDir, string $dbFile, array $extraEnv, int $count): array
    {
        $processes = [];
        $pipesByWorker = [];
        $baseEnv = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'APP_KEY' => (string) config('app.key'),
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'BCRYPT_ROUNDS' => '4',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $dbFile,
            'DB_URL' => '',
            'PAYHUB_APP_BASE' => base_path(),
            'PAYHUB_BARRIER_DIR' => $barrierDir,
            'PAYHUB_WORKERS' => (string) $count,
        ], $extraEnv);

        for ($i = 0; $i < $count; $i++) {
            $env = array_merge($baseEnv, ['PAYHUB_WORKER_INDEX' => (string) $i]);
            $proc = proc_open(
                [PHP_BINARY, $script],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                $env
            );
            $this->assertIsResource($proc);
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $processes[$i] = $proc;
            $pipesByWorker[$i] = $pipes;
        }

        // Attendre que TOUS les workers soient prêts avant d'ouvrir la barrière (vrai départ simultané).
        $deadline = microtime(true) + 15.0;
        while (microtime(true) < $deadline) {
            $ready = count(glob($barrierDir.'/ready_*') ?: []);
            if ($ready >= $count) {
                break;
            }

            foreach ($processes as $proc) {
                if (! proc_get_status($proc)['running']) {
                    break 2; // Un worker a échoué avant la barrière : collecter immédiatement son stderr.
                }
            }

            usleep(10_000);
        }
        touch($barrierDir.'/go');

        $results = [];
        foreach ($processes as $i => $proc) {
            $out = '';
            $err = '';
            while (true) {
                $out .= stream_get_contents($pipesByWorker[$i][1]) ?: '';
                $err .= stream_get_contents($pipesByWorker[$i][2]) ?: '';
                $status = proc_get_status($proc);
                if (! $status['running']) {
                    $out .= stream_get_contents($pipesByWorker[$i][1]) ?: '';
                    $err .= stream_get_contents($pipesByWorker[$i][2]) ?: '';
                    break;
                }
                usleep(5_000);
            }
            fclose($pipesByWorker[$i][1]);
            fclose($pipesByWorker[$i][2]);
            $exit = proc_close($proc);
            $trimmed = trim($out);
            $stderr = trim($err);
            $this->assertNotSame('', $trimmed, "Worker {$i} (exit {$exit}) stderr: {$stderr}");
            $results[$i] = ($exit !== 0 || $trimmed === 'error') && $stderr !== ''
                ? $trimmed.' ['.$stderr.']'
                : $trimmed;
        }

        return $results;
    }

    private function nativeWorkerCode(): string
    {
        return <<<'PHP'
<?php
$base = getenv('PAYHUB_APP_BASE');
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$dir = getenv('PAYHUB_BARRIER_DIR');
$idx = (int) getenv('PAYHUB_WORKER_INDEX');
$total = (int) getenv('PAYHUB_WORKERS');
$companyId = (int) getenv('PAYHUB_COMPANY_ID');

touch($dir.'/ready_'.$idx);
$deadline = microtime(true) + 15.0;
while (! file_exists($dir.'/go') && microtime(true) < $deadline) {
    usleep(2000);
}

try {
    $company = App\Domain\Merchant\Models\Company::withoutTenancy()->findOrFail($companyId);
    if (getenv('PAYHUB_MODE') === 'debit') {
        try {
            app(App\Domain\Wallet\Services\WalletService::class)->debitWallet(
                $company, 200, 'BIF', null, 'Concurrent '.$idx, 'race_debit', 'worker-'.$idx, 'debit'
            );
            echo 'ok';
        } catch (App\Shared\Exceptions\InsufficientFundsException) {
            echo 'insufficient';
        }
    } else {
        $result = app(App\Domain\Payment\Services\PaymentEngineService::class)->createPaymentResult([
            'company_id' => $companyId,
            'amount' => 2500,
            'currency' => 'BIF',
            'idempotency_key' => 'parallel-order-1',
        ]);
        echo $result['replayed'] ? 'replayed' : 'created';
    }
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
    echo 'error';
    exit(1);
}
PHP;
    }
}
