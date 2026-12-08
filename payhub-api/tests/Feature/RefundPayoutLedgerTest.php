<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Payout\Services\PayoutService;
use App\Domain\Refund\Services\RefundService;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Domain\Wallet\Services\WalletService;
use App\Domain\Webhook\Services\WebhookService;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\PayoutMethod;
use App\Shared\Enums\PayoutStatus;
use App\Shared\Enums\RefundStatus;
use App\Shared\Enums\WalletTransactionType;
use App\Shared\Exceptions\InsufficientFundsException;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RefundPayoutLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_then_full_refund_debits_merchant_wallet_once_and_balances_ledger(): void
    {
        [$company, $payment, $wallet] = $this->settledBifPayment();
        $refunds = app(RefundService::class);
        $ledger = app(LedgerService::class);
        $clearingCode = LedgerService::pspClearingCode((int) $payment->provider_id);

        // 1. Remboursement partiel de 4 000 BIF : réservation du remboursable dès la création.
        $partial = $refunds->createRefund($payment, ['amount' => 4_000, 'reason' => 'Produit défectueux']);
        $this->assertSame(RefundStatus::PENDING, $partial->status);
        $this->assertSame(PaymentStatus::REFUND_PENDING, $payment->fresh()->status);
        $this->assertSame(6_000, $refunds->getRefundableAmount($payment->fresh(), includeInFlight: true));
        $this->assertSame(9_750, (int) $wallet->fresh()->balance); // pas encore débité

        // Un second remboursement de 7 000 BIF dépasserait les 6 000 restants → 422.
        try {
            $refunds->createRefund($payment->fresh(), ['amount' => 7_000]);
            $this->fail('ValidationException attendue (double remboursement / dépassement).');
        } catch (ValidationException) {
            // attendu
        }

        // 2. Confirmation PSP du remboursement partiel → débit marchand de 4 000 BIF.
        $refunds->completeRefund($partial, 're_partial_1');
        $wallet->refresh();
        $this->assertSame(5_750, (int) $wallet->balance);
        $this->assertSame(5_750, (int) $wallet->ledger_balance);
        // psp_clearing : D 10 000 (encaissement) - C 4 000 (remboursement) = 6 000.
        $this->assertSame(6_000, $ledger->getAccountBalanceMinor((int) $company->id, $clearingCode, 'BIF'));
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        $this->assertSame(1, WalletTransaction::withoutTenancy()->where('type', WalletTransactionType::REFUND->value)->count());

        // Rejeu de completeRefund → strictement idempotent (aucun second débit).
        $refunds->completeRefund($partial, 're_partial_1');
        $this->assertSame(5_750, (int) $wallet->fresh()->balance);
        $this->assertSame(1, WalletTransaction::withoutTenancy()->where('type', WalletTransactionType::REFUND->value)->count());

        // 3. Subtilité financière : le remboursement porte sur le BRUT client (10 000), mais le marchand
        //    n'a été crédité que du NET (9 750 après 250 de frais). Sans autre fonds, solder 6 000 est refusé.
        $final = $refunds->createRefund($payment->fresh(), ['amount' => 6_000]);
        try {
            $refunds->completeRefund($final, 're_final_without_funds');
            $this->fail('InsufficientFundsException attendue : 6 000 > 5 750 (frais plateforme déjà prélevés).');
        } catch (InsufficientFundsException) {
            $this->assertSame(5_750, (int) $wallet->fresh()->balance);
            $this->assertSame(RefundStatus::PENDING, $final->fresh()->status);
        }

        // Approvisionnement complémentaire de 1 000 BIF (autres encaissements du marchand) → remboursement total possible.
        app(WalletService::class)->creditWallet($company, 1_000, 'BIF', null, 'Autres ventes', 'funding', 'topup-1', 'credit');
        $refunds->completeRefund($final, 're_final_2');

        $wallet->refresh();
        $this->assertSame(750, (int) $wallet->balance); // 9 750 + 1 000 - 10 000 = 750
        $this->assertSame(750, (int) $wallet->ledger_balance);
        $this->assertSame(0, $refunds->getRefundableAmount($payment->fresh()));
        // psp_clearing est intégralement soldé (D 10 000 - C 4 000 - C 6 000 = 0).
        $this->assertSame(0, $ledger->getAccountBalanceMinor((int) $company->id, $clearingCode, 'BIF'));
        // Les frais plateforme encaissés restent acquis (250 BIF), ledger global équilibré.
        $this->assertSame(250, $ledger->getAccountBalanceMinor((int) $company->id, LedgerService::GATEWAY_FEES_REVENUE, 'BIF'));

        foreach (DB::table('ledger_entries')->distinct()->pluck('transaction_uuid') as $uuid) {
            $ledger->assertTransactionBalanced((string) $uuid, 'BIF');
        }
    }

    public function test_failed_and_cancelled_refunds_restore_settled_payment_status(): void
    {
        [$company, $payment, $wallet] = $this->settledBifPayment();
        $refunds = app(RefundService::class);

        $failed = $refunds->createRefund($payment, ['amount' => 2_000]);
        $refunds->failRefund($failed, 'PSP indisponible');
        $this->assertSame(RefundStatus::FAILED, $failed->fresh()->status);
        $this->assertSame(PaymentStatus::SUCCESS, $payment->fresh()->status);
        $this->assertSame(9_750, (int) $wallet->fresh()->balance);

        $cancelled = $refunds->createRefund($payment->fresh(), ['amount' => 1_000]);
        $refunds->cancelRefund($cancelled);
        $this->assertSame(RefundStatus::CANCELLED, $cancelled->fresh()->status);
        $this->assertSame(PaymentStatus::SUCCESS, $payment->fresh()->status);

        // Après un remboursement partiel réussi puis un autre annulé → le paiement reste REFUNDED (partiellement remboursé).
        $succeeded = $refunds->createRefund($payment->fresh(), ['amount' => 1_500]);
        $refunds->completeRefund($succeeded);
        $afterPartial = $refunds->createRefund($payment->fresh(), ['amount' => 500]);
        $refunds->cancelRefund($afterPartial);

        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        $this->assertSame(8_250, (int) $wallet->fresh()->balance);
    }

    public function test_refund_exceeding_merchant_available_balance_rolls_back_and_stays_pending(): void
    {
        [$company, $payment, $wallet] = $this->settledBifPayment();
        $refunds = app(RefundService::class);

        // Le marchand retire 5 000 BIF : il ne reste que 4 750 BIF disponibles.
        app(WalletService::class)->debitWallet($company, 5_000, 'BIF', null, 'Retrait', 'manual', 'wd-1', 'debit');
        $this->assertSame(4_750, (int) $wallet->fresh()->balance);

        $refund = $refunds->createRefund($payment, ['amount' => 6_000]);

        $entriesBefore = DB::table('ledger_entries')->count();
        try {
            $refunds->completeRefund($refund, 're_insufficient');
            $this->fail('InsufficientFundsException attendue : 6 000 > 4 750.');
        } catch (InsufficientFundsException) {
            // attendu
        }

        $this->assertSame($entriesBefore, DB::table('ledger_entries')->count());
        $this->assertSame(RefundStatus::PENDING, $refund->fresh()->status);
        $this->assertSame(PaymentStatus::REFUND_PENDING, $payment->fresh()->status);
        $this->assertSame(4_750, (int) $wallet->fresh()->balance);
    }

    public function test_provider_refunded_webhook_settles_local_refund_or_creates_accounted_refund(): void
    {
        [$company, $payment, $wallet] = $this->settledBifPayment();
        $webhooks = app(WebhookService::class);

        // Cas A : remboursement externe initié depuis le dashboard PSP (montant cumulé amount_refunded = 3 000).
        $webhooks->processProviderWebhook([
            'company_id' => $company->id, 'provider_id' => $payment->provider_id, 'payment_id' => $payment->id,
            'external_event_id' => 'evt_ext_refund_1', 'event' => 'payment.refunded',
            'payload' => ['refund_id' => 're_ext_1', 'amount_refunded' => 3_000], 'status' => 'received',
        ]);

        $this->assertSame(6_750, (int) $wallet->fresh()->balance);
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);

        // Rejeu avec le MÊME cumul 3 000 → delta = 0 → aucun débit supplémentaire.
        $webhooks->processProviderWebhook([
            'company_id' => $company->id, 'provider_id' => $payment->provider_id, 'payment_id' => $payment->id,
            'external_event_id' => 'evt_ext_refund_1_retry', 'event' => 'payment.refunded',
            'payload' => ['refund_id' => 're_ext_1', 'amount_refunded' => 3_000], 'status' => 'received',
        ]);
        $this->assertSame(6_750, (int) $wallet->fresh()->balance);

        // Cas B : remboursement initié sur PayHub puis confirmé par webhook payment.refunded.
        $local = app(RefundService::class)->createRefund($payment->fresh(), ['amount' => 1_250]);
        $webhooks->processProviderWebhook([
            'company_id' => $company->id, 'provider_id' => $payment->provider_id, 'payment_id' => $payment->id,
            'external_event_id' => 'evt_local_refund_ok', 'event' => 'payment.refunded',
            'payload' => ['refund_id' => 're_local_2'], 'status' => 'received',
        ]);

        $this->assertSame(RefundStatus::SUCCESS, $local->fresh()->status);
        $this->assertSame(5_500, (int) $wallet->fresh()->balance);
    }

    public function test_payout_freezes_at_creation_captures_without_double_debit_and_unfreezes_on_failure(): void
    {
        [$company, $payment, $wallet] = $this->settledBifPayment();
        $payouts = app(PayoutService::class);
        $ledger = app(LedgerService::class);

        // Solde initial : 9 750 BIF. Retrait 1 de 4 000 → gel.
        $payout1 = $payouts->createPayout($company, $this->payoutData(4_000));
        $wallet->refresh();
        $this->assertSame(9_750, (int) $wallet->balance);
        $this->assertSame(4_000, (int) $wallet->frozen_amount);
        $this->assertSame(5_750, $wallet->getAvailableBalance());
        $this->assertSame(5_750, (int) $wallet->ledger_balance);

        // Retrait 2 de 6 000 > 5 750 disponibles → 422, aucune ligne payout ni mouvement créée.
        try {
            $payouts->createPayout($company, $this->payoutData(6_000));
            $this->fail('ValidationException attendue (solde disponible insuffisant).');
        } catch (ValidationException) {
            // attendu
        }
        $this->assertSame(1, DB::table('payouts')->count());

        // Retrait 2 valide de 2 000 → gel cumulé 6 000, disponible 3 750.
        $payout2 = $payouts->createPayout($company, $this->payoutData(2_000));
        $wallet->refresh();
        $this->assertSame(9_750, (int) $wallet->balance);
        $this->assertSame(6_000, (int) $wallet->frozen_amount);
        $this->assertSame(3_750, $wallet->getAvailableBalance());

        // Exécution du retrait 1 : CAPTURE des fonds gelés (balance 9 750 - 4 000 = 5 750 ; frozen 6 000 - 4 000 = 2 000).
        // Avec l'ancien code (unfreeze + debit), le débit était refusé ou débité deux fois : ici disponible reste 3 750.
        $payouts->processPayout($payout1);
        $payouts->completePayout($payout1, 'po_ext_1');
        $wallet->refresh();
        $this->assertSame(PayoutStatus::COMPLETED, $payout1->fresh()->status);
        $this->assertSame(5_750, (int) $wallet->balance);
        $this->assertSame(2_000, (int) $wallet->frozen_amount);
        $this->assertSame(3_750, $wallet->getAvailableBalance());
        $this->assertSame(3_750, (int) $wallet->ledger_balance);
        // Transit soldé après exécution (0) et trésorerie PSP décrémentée du retrait (10 000 - 4 000 = 6 000).
        $this->assertSame(0, $ledger->getAccountBalanceMinor((int) $company->id, LedgerService::PAYOUT_SETTLEMENT, 'BIF'));
        $clearingCode = LedgerService::pspClearingCode($payout1->provider_id !== null ? (int) $payout1->provider_id : null);
        $this->assertSame(6_000, $ledger->getAccountBalanceMinor((int) $company->id, $clearingCode, 'BIF'));

        // Rejeu de completePayout → idempotent (aucune seconde capture).
        $payouts->completePayout($payout1, 'po_ext_1');
        $this->assertSame(5_750, (int) $wallet->fresh()->balance);

        // Échec du retrait 2 : DÉGEL sans modifier le solde total (5 750 inchangé, frozen 0, disponible 5 750).
        $payouts->failPayout($payout2, 'Compte mobile money fermé');
        $wallet->refresh();
        $this->assertSame(PayoutStatus::FAILED, $payout2->fresh()->status);
        $this->assertSame(5_750, (int) $wallet->balance);
        $this->assertSame(0, (int) $wallet->frozen_amount);
        $this->assertSame(5_750, $wallet->getAvailableBalance());
        $this->assertSame(5_750, (int) $wallet->ledger_balance);

        // Annulation d'un nouveau retrait de 1 000 → dégel identique.
        $payout3 = $payouts->createPayout($company, $this->payoutData(1_000));
        $this->assertSame(1_000, (int) $wallet->fresh()->frozen_amount);
        $payouts->cancelPayout($payout3);
        $wallet->refresh();
        $this->assertSame(PayoutStatus::CANCELLED, $payout3->fresh()->status);
        $this->assertSame(5_750, (int) $wallet->balance);
        $this->assertSame(0, (int) $wallet->frozen_amount);

        // Toutes les transactions comptables de l'entreprise restent équilibrées.
        foreach (DB::table('ledger_entries')->where('company_id', $company->id)->distinct()->pluck('transaction_uuid') as $uuid) {
            $ledger->assertTransactionBalanced((string) $uuid, 'BIF');
        }
    }

    public function test_viewer_role_cannot_mutate_wallet_or_write_ledger_entries(): void
    {
        (new RolePermissionSeeder)->run();
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $viewer = $this->makeTenantUser($company, 'viewer');
        $owner = $this->makeTenantUser($company, 'merchant_owner');
        $viewerToken = $viewer->createToken('viewer')->plainTextToken;
        $ownerToken = $owner->createToken('owner')->plainTextToken;

        // Le propriétaire provisionne le wallet avec 10 000 BIF (approvisionnement initial équilibré).
        $this->withHeaders(['Authorization' => 'Bearer '.$ownerToken])
            ->postJson("/api/v1/wallet/company/{$company->id}", ['currency' => 'BIF', 'balance' => 10_000])
            ->assertCreated()
            ->assertJsonPath('data.balance', 10_000);

        $asViewer = fn () => tap($this, function (): void {
            $this->flushHeaders();
            $this->app['auth']->forgetGuards();
        })->withHeaders(['Authorization' => 'Bearer '.$viewerToken]);

        // Lecture autorisée pour viewer.
        $asViewer()->getJson("/api/v1/wallet/company/{$company->id}/BIF")->assertOk()->assertJsonPath('data.balance', 10_000);
        $asViewer()->getJson("/api/v1/ledger/company/{$company->id}/balance")->assertOk()->assertJsonPath('data.balance', 10_000);

        // Écritures interdites (403) : création wallet, gel, dégel, ajustement comptable.
        $asViewer()->postJson("/api/v1/wallet/company/{$company->id}", ['currency' => 'USD'])->assertForbidden();
        $asViewer()->postJson("/api/v1/wallet/company/{$company->id}/BIF/freeze")->assertForbidden();
        $asViewer()->postJson("/api/v1/wallet/company/{$company->id}/BIF/unfreeze")->assertForbidden();

        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->sole();
        $asViewer()->postJson("/api/v1/ledger/company/{$company->id}", [
            'wallet_id' => $wallet->id, 'type' => 'debit', 'amount' => 10_000, 'reference' => 'forged-debit',
        ])->assertForbidden();

        $this->assertSame(10_000, (int) $wallet->fresh()->balance);

        // Le propriétaire, lui, peut enregistrer un ajustement débit équilibré (contre platform_suspense).
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$ownerToken])
            ->postJson("/api/v1/ledger/company/{$company->id}", [
                'wallet_id' => $wallet->id, 'type' => 'debit', 'amount' => 2_500, 'reference' => 'adj-1',
            ])
            ->assertCreated()
            ->assertJsonPath('balanced', true)
            ->assertJsonPath('wallet_balance', 7_500);

        $this->assertSame(7_500, (int) $wallet->fresh()->balance);
        $this->assertSame(7_500, (int) $wallet->fresh()->ledger_balance);
    }

    public function test_unbalanced_manual_journal_via_http_is_rejected_and_persists_nothing(): void
    {
        (new RolePermissionSeeder)->run();
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $owner = $this->makeTenantUser($company, 'merchant_owner');
        $token = $owner->createToken('owner')->plainTextToken;

        // postTransaction lève UnbalancedLedgerException → HTTP 500 contrôlé et zéro ligne persistée.
        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson("/api/v1/ledger/company/{$company->id}", [
                'currency' => 'BIF',
                'postings' => [
                    ['account' => 'psp_clearing:0', 'debit' => 1_000],
                    ['account' => 'gateway_fees_revenue', 'credit' => 999],
                ],
            ])
            ->assertStatus(500);

        $this->assertSame(0, DB::table('ledger_entries')->count());
    }

    // ==================== Helpers ====================

    /**
     * @return array{0: Company, 1: Payment, 2: Wallet}
     */
    private function settledBifPayment(): array
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $engine = app(PaymentEngineService::class);
        $payment = $engine->createPayment(['company_id' => $company->id, 'amount' => 10_000, 'currency' => 'BIF']);
        $engine->confirmPayment($payment, ['provider_transaction_id' => 'txn_seed_'.bin2hex(random_bytes(4))]);

        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->sole();
        $this->assertSame(9_750, (int) $wallet->balance);

        return [$company, $payment->fresh(), $wallet];
    }

    /**
     * @return array<string, mixed>
     */
    private function payoutData(int $amountMinor): array
    {
        return [
            'amount' => $amountMinor,
            'currency' => 'BIF',
            'payout_method' => PayoutMethod::MOBILE_MONEY->value,
            'destination_details' => [
                'phone_number' => '+25779000000',
                'provider' => 'Lumicash',
            ],
        ];
    }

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
}
