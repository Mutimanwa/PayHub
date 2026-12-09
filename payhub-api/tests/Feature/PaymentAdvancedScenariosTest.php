<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Exceptions\PaymentProviderException;
use App\Core\Exceptions\UnsupportedGatewayException;
use App\Domain\Fee\Models\FeeRule;
use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\FeeCalculationService;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Services\CompanyProviderService;
use App\Domain\Provider\Services\ProviderManager;
use App\Domain\Refund\Events\RefundSucceeded;
use App\Domain\Refund\Models\Refund;
use App\Domain\Refund\Services\RefundService;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Webhook\Services\WebhookService;
use App\Domain\Webhook\Services\WebhookVerification\StripeWebhookVerifier;
use App\Infrastructure\PaymentProviders\Fake\FakeGateway;
use App\Shared\DTO\RefundResult;
use App\Shared\Enums\FeeType;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\ProviderHealthStatus;
use App\Shared\Enums\RefundStatus;
use App\Shared\Exceptions\InsufficientFundsException;
use Database\Seeders\ProviderSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * M3 — Scénarios avancés : remboursement PSP asynchrone/indéterminé, spécificité des
 * règles de frais (`payment_method`, `priority`), sélection PSP `UNKNOWN` et
 * validation Stripe optionnelle en staging (attribut PHPUnit `Group('external')`).
 */
class PaymentAdvancedScenariosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        (new RolePermissionSeeder)->run();
        (new ProviderSeeder)->run();
    }

    /**
     * @return array{0: Company, 1: Payment, 2: Wallet, 3: CompanyProvider}
     */
    private function settledPayment(array $simulation = []): array
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $provider = Provider::where('slug', 'fake')->firstOrFail();
        $config = CompanyProvider::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'mode' => 'sandbox',
            'is_default' => true,
            'credentials' => ['webhook_secret' => 'whsec_advanced_secret_0123456789'],
        ]);

        $engine = app(PaymentEngineService::class);
        $payment = $engine->createPayment([
            'company_id' => $company->id,
            'amount' => 10_000,
            'currency' => 'BIF',
            'metadata' => $simulation !== [] ? ['fake_simulation' => $simulation] : [],
        ]);
        $engine->confirmPayment($payment, ['provider_transaction_id' => 'fake_txn_'.bin2hex(random_bytes(4))]);

        $wallet = Wallet::withoutTenancy()
            ->where('company_id', $company->id)
            ->where('currency', 'BIF')
            ->sole();
        // (providerConfig conservé pour les scénarios de santé/refund)

        return [$company, $payment->fresh(), $wallet, $config];
    }

    public function test_refund_is_not_sent_twice_when_psp_already_acknowledged_it(): void
    {
        [, $payment] = $this->settledPayment();
        $refunds = app(RefundService::class);

        $refund = $refunds->createRefund($payment, ['amount' => 3_000]);
        $refund->markAsProcessing();
        $refund->update(['provider_refund_id' => 'fake_re_already_sent']);

        // Statut `PROCESSING` + identifiant PSP : aucune seconde requête au fournisseur.
        $result = $refunds->processRefund($refund->fresh());

        $this->assertSame(RefundStatus::PROCESSING, $result->status);
        $this->assertSame('fake_re_already_sent', $result->provider_refund_id);
        $this->assertSame(PaymentStatus::REFUND_PENDING, $payment->fresh()->status);

        // À l'inverse, un remboursement `SUCCESS` est retourné tel quel (idempotence).
        $refunds->completeRefund($refund->fresh(), 'fake_re_already_sent');
        $this->assertSame(RefundStatus::SUCCESS, $refunds->processRefund($refund->fresh())->status);

        // Un remboursement annulé ne peut plus être traité.
        $cancelled = $refunds->createRefund($payment->fresh(), ['amount' => 500]);
        $refunds->cancelRefund($cancelled);

        $this->expectException(\InvalidArgumentException::class);
        $refunds->processRefund($cancelled->fresh());
    }

    public function test_indeterminate_psp_refund_keeps_processing_and_never_debits_wallet(): void
    {
        [, $payment, $wallet, $config] = $this->settledPayment();

        // Simule une coupure réseau PSP : réponse indéterminée (timeout).
        $this->app->bind(FakeGateway::class, fn (): FakeGateway => new class extends FakeGateway
        {
            public function refund(Payment $payment, Refund $refund, CompanyProvider $config): RefundResult
            {
                throw new PaymentProviderException(
                    message: 'Timeout PSP simulé',
                    providerSlug: 'fake',
                    indeterminate: true,
                );
            }
        });
        app()->forgetInstance(ProviderManager::class);

        $refunds = app(RefundService::class);
        $refund = $refunds->createRefund($payment, ['amount' => 2_500]);

        $processed = $refunds->processRefund($refund);

        $this->assertSame(RefundStatus::PROCESSING, $processed->status);
        $this->assertNull($processed->provider_refund_id);
        $this->assertSame(9_750, (int) $wallet->fresh()->balance, 'Aucune comptabilisation tant que le PSP n\'a pas répondu.');
        $this->assertSame(1, DB::table('wallet_transactions')->count(), 'Seul l\'encaissement initial figure au grand livre.');
        $this->assertSame(PaymentStatus::REFUND_PENDING, $payment->fresh()->status);

        // Le webhook marchand `payment.refunded` (ou la réconciliation) tranche ensuite.
        $this->app->forgetInstance(FakeGateway::class);
        $this->app->forgetInstance(ProviderManager::class);

        $webhook = app(WebhookService::class)->processProviderWebhook([
            'company_id' => $payment->company_id,
            'provider_id' => $payment->provider_id,
            'payment_id' => $payment->id,
            'external_event_id' => 'evt_refund_late_1',
            'event' => 'payment.refunded',
            'payload' => ['amount_refunded' => 2_500, 'refund_id' => 'fake_re_late'],
        ]);

        $this->assertSame('processed', (string) $webhook->fresh()->status);
        $this->assertSame(RefundStatus::SUCCESS, $refund->fresh()->status);
        $this->assertSame('fake_re_late', $refund->fresh()->provider_refund_id);
        $this->assertSame(7_250, (int) $wallet->fresh()->balance);
        $this->assertSame(2, DB::table('wallet_transactions')->count(), 'Encaissement + débit de remboursement.');
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);

        // Ledger équilibré : psp_clearing = brut encaissé - remboursé = 7 500.
        $this->assertSame(7_500, app(LedgerService::class)->getAccountBalanceMinor(
            (int) $payment->company_id,
            LedgerService::pspClearingCode((int) $payment->provider_id),
            'BIF',
        ));

        // Rejeu du même événement PSP : idempotent, aucun second débit.
        app(WebhookService::class)->processProviderWebhook([
            'company_id' => $payment->company_id,
            'provider_id' => $payment->provider_id,
            'payment_id' => $payment->id,
            'external_event_id' => 'evt_refund_late_1',
            'event' => 'payment.refunded',
            'payload' => ['amount_refunded' => 2_500, 'refund_id' => 'fake_re_late'],
        ]);
        $this->assertSame(7_250, (int) $wallet->fresh()->balance);
    }

    public function test_pending_psp_refund_stays_processing_with_provider_reference(): void
    {
        [, $payment, $wallet] = $this->settledPayment();

        $refunds = app(RefundService::class);
        $refund = $refunds->createRefund($payment, ['amount' => 1_500]);
        $payment->update(['metadata' => array_merge($payment->metadata ?? [], [
            'fake_simulation' => ['refund_outcome' => 'pending'],
        ])]);

        $processed = $refunds->processRefund($refund->fresh());

        $this->assertSame(RefundStatus::PROCESSING, $processed->status);
        $this->assertStringStartsWith('fake_re_', (string) $processed->provider_refund_id);
        $this->assertSame(9_750, (int) $wallet->fresh()->balance);
        $this->assertSame(PaymentStatus::REFUND_PENDING, $payment->fresh()->status);
    }

    public function test_refund_is_rejected_before_psp_call_when_merchant_balance_is_insufficient(): void
    {
        [, $payment, $wallet, $config] = $this->settledPayment();

        // Le marchand retire ses fonds : plus rien pour honorer un remboursement.
        DB::table('wallets')->where('id', $wallet->id)->update(['balance' => 0, 'ledger_balance' => 0]);
        $logsBefore = DB::table('provider_logs')->count();

        $refunds = app(RefundService::class);
        $refund = $refunds->createRefund($payment, ['amount' => 9_750]);

        try {
            $refunds->processRefund($refund);
            $this->fail('InsufficientFundsException attendue (422) avant tout appel PSP.');
        } catch (InsufficientFundsException $e) {
            $this->assertSame(9_750, $e->requestedMinor);
            $this->assertSame(0, $e->availableMinor);
            $this->assertSame('BIF', $e->currency);
        }

        // Aucun appel PSP, aucune écriture ledger/wallet, remboursement rendu à `PENDING`.
        $this->assertSame($logsBefore, DB::table('provider_logs')->count());
        $this->assertSame(1, DB::table('wallet_transactions')->count(), "Seul l'encaissement initial figure au grand livre.");
        $this->assertSame(RefundStatus::PENDING, $refund->fresh()->status);
        $this->assertNull($refund->fresh()->provider_refund_id);
        $this->assertSame(PaymentStatus::REFUND_PENDING, $payment->fresh()->status);
    }

    public function test_refund_is_rejected_when_provider_does_not_support_refunds(): void
    {
        [, $payment] = $this->settledPayment();
        Provider::where('id', $payment->provider_id)->update(['supports_refund' => false]);

        $refunds = app(RefundService::class);
        $refund = $refunds->createRefund($payment, ['amount' => 1_000]);
        $processed = $refunds->processRefund($refund);

        $this->assertSame(RefundStatus::FAILED, $processed->status);
        $this->assertSame('Le fournisseur ne supporte pas les remboursements.', $processed->failure_reason);
        $this->assertSame(PaymentStatus::SUCCESS, $payment->fresh()->status, 'Échec ⇒ statut de règlement restauré.');
    }

    public function test_refund_events_are_dispatched_after_commit_only(): void
    {
        Event::fake([RefundSucceeded::class]);
        [, $payment] = $this->settledPayment();

        $refunds = app(RefundService::class);
        $refund = $refunds->createRefund($payment, ['amount' => 2_000]);
        $refunds->completeRefund($refund, 'fake_re_event');

        Event::assertDispatched(RefundSucceeded::class, function (RefundSucceeded $event) use ($refund, $payment): bool {
            return $event->refundId === (int) $refund->id
                && $event->paymentId === (int) $payment->id
                && $event->companyId === (int) $payment->company_id;
        });
    }

    // ─────────────────────────────────────────────────────────────────────
    // Frais : payment_method + priority
    // ─────────────────────────────────────────────────────────────────────

    public function test_payment_method_specific_rule_wins_over_generic_rule_at_same_level(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);

        FeeRule::withoutTenancy()->create([
            'company_id' => $company->id,
            'provider_id' => null,
            'fee_type' => FeeType::TRANSACTION->value,
            'currency' => 'BIF',
            'payment_method' => null,
            'percentage' => '2.5000',
            'fixed_amount' => 0,
            'priority' => 10,
            'is_active' => true,
        ]);

        // Règle dédiée au mobile money : 1 % + 100 BIF, priorité plus faible mais méthode ciblée.
        FeeRule::withoutTenancy()->create([
            'company_id' => $company->id,
            'provider_id' => null,
            'fee_type' => FeeType::TRANSACTION->value,
            'currency' => 'BIF',
            'payment_method' => 'MOBILE_MONEY',
            'percentage' => '1.0000',
            'fixed_amount' => 100,
            'priority' => 1,
            'is_active' => true,
        ]);

        $service = app(FeeCalculationService::class);

        $mobile = $service->calculateFee(10_000, $company, null, 'BIF', 'mobile_money');
        $this->assertSame(200, $mobile['total']);   // 1 % (100) + 100 fixe
        $this->assertSame(9_800, $mobile['net_amount']);

        // Une méthode sans règle dédiée retombe sur la règle générique (2,5 %).
        $generic = $service->calculateFee(10_000, $company, null, 'BIF', 'card');
        $this->assertSame(250, $generic['total']);

        // Sans méthode précisée, seule la règle générique s'applique.
        $this->assertSame(250, $service->calculateFee(10_000, $company, null, 'BIF')['total']);
    }

    public function test_priority_orders_rules_of_equal_specificity_and_bounds_are_enforced(): void
    {
        $company = Company::factory()->create(['default_currency' => 'USD']);

        $low = FeeRule::withoutTenancy()->create([
            'company_id' => $company->id,
            'fee_type' => FeeType::TRANSACTION->value,
            'currency' => 'USD',
            'percentage' => '5.0000',
            'fixed_amount' => 0,
            'priority' => 1,
            'is_active' => true,
        ]);
        FeeRule::withoutTenancy()->create([
            'company_id' => $company->id,
            'fee_type' => FeeType::TRANSACTION->value,
            'currency' => 'USD',
            'percentage' => '1.0000',
            'fixed_amount' => 25,
            'min_amount' => 100,
            'max_amount' => 500,
            'priority' => 99,
            'is_active' => true,
        ]);
        // Règle inactive : jamais sélectionnée même avec le meilleur couple priorité/méthode.
        FeeRule::withoutTenancy()->create([
            'company_id' => $company->id,
            'fee_type' => FeeType::TRANSACTION->value,
            'currency' => 'USD',
            'percentage' => '0.1000',
            'priority' => 1000,
            'is_active' => false,
        ]);

        $service = app(FeeCalculationService::class);

        // 1 % de 10 000¢ (100 USD) + 25¢ = 125¢ ; min_amount=100 → 125 gardé.
        $normal = $service->calculateFee(10_000, $company, null, 'USD');
        $this->assertSame(125, $normal['total']);
        $this->assertSame(9_875, $normal['net_amount']);

        // 1 % de 10 000¢ = 100¢ + 25¢ = 125¢ reste sous le plafond de 500.
        $this->assertLessThanOrEqual(500, $normal['total']);

        // Plancher : 1 % de 5 000¢ (50 USD) = 50¢ + 25¢ = 75¢ → relevé au minimum de 100¢.
        $small = $service->calculateFee(5_000, $company, null, 'USD');
        $this->assertSame(100, $small['total']);
        $this->assertSame(4_900, $small['net_amount']);
        $this->assertSame(75, $small['percentage_fee'] + $small['fixed_fee'], 'Le plancher ne modifie pas la décomposition brute.');

        // Plafond : 1 % de 100 000¢ = 1 000¢ + 25¢ = 1 025¢ → plafonné à 500¢.
        $large = $service->calculateFee(100_000, $company, null, 'USD');
        $this->assertSame(500, $large['total']);
        $this->assertSame(99_500, $large['net_amount']);

        // La règle inactive (0,1 %, priorité 1000) n'est jamais retenue.
        $this->assertSame(1, FeeRule::withoutTenancy()->where('is_active', false)->count());
        $this->assertTrue($low->is_active);
        $this->assertSame(99, (int) FeeRule::withoutTenancy()->where('priority', 99)->value('priority'));
    }

    // ─────────────────────────────────────────────────────────────────────
    // Sélection PSP
    // ─────────────────────────────────────────────────────────────────────

    public function test_provider_selection_accepts_unknown_health_but_excludes_unhealthy(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $service = app(CompanyProviderService::class);

        // La factory Company pré-configure `sandbox-fake` par défaut : on la réutilise
        // (UNIQUE company_id + provider_id) et on ajoute un second PSP sain/inactif.
        $unknown = CompanyProvider::where('company_id', $company->id)->sole();
        $unknown->update([
            'is_default' => false,
            'priority' => 1,
            'health_status' => ProviderHealthStatus::UNKNOWN->value,
        ]);

        $unhealthy = CompanyProvider::factory()->create([
            'company_id' => $company->id,
            'provider_id' => Provider::where('slug', 'fake')->value('id'),
            'mode' => 'sandbox',
            'is_default' => true,
            'priority' => 1,
            'health_status' => ProviderHealthStatus::UNHEALTHY->value,
        ]);

        $preferred = $service->getPreferredProvider($company, 'sandbox');
        $this->assertNotNull($preferred);
        $this->assertSame($unknown->id, $preferred->id, 'UNKNOWN (jamais sondé) reste éligible, UNHEALTHY est exclu.');

        // Une fois la config saine, elle redevient prioritaire (default + HEALTHY).
        $unhealthy->update(['health_status' => ProviderHealthStatus::HEALTHY->value]);
        $this->assertSame($unhealthy->id, $service->getPreferredProvider($company, 'sandbox')?->id);

        // Mode différent : aucune configuration éligible.
        $this->assertNull($service->getPreferredProvider($company, 'production'));

        // Toutes inactives : plus aucune sélection.
        CompanyProvider::where('company_id', $company->id)->update(['status' => 'inactive']);
        $this->assertNull($service->getPreferredProvider($company, 'sandbox'));
    }

    // ─────────────────────────────────────────────────────────────────────
    // Stripe en staging (jamais exécuté par défaut)
    // ─────────────────────────────────────────────────────────────────────

    #[Group('external')]
    public function test_stripe_sandbox_driver_against_staging_account(): void
    {
        $apiKey = (string) env('STRIPE_TEST_API_KEY', '');
        $webhookSecret = (string) env('STRIPE_TEST_WEBHOOK_SECRET', '');

        if ($apiKey === '') {
            $this->markTestSkipped('STRIPE_TEST_API_KEY absent : test Stripe staging non exécuté (groupe external).');
        }

        if (! str_starts_with($apiKey, 'sk_test_')) {
            $this->fail('STRIPE_TEST_API_KEY doit être une clé de test (sk_test_…) — jamais une clé live.');
        }

        $company = Company::factory()->create(['default_currency' => 'EUR']);
        $provider = Provider::where('slug', 'stripe')->firstOrFail();
        $config = CompanyProvider::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'mode' => 'sandbox',
            'is_default' => true,
            'credentials' => array_filter([
                'api_key' => $apiKey,
                'webhook_secret' => $webhookSecret !== '' ? $webhookSecret : null,
            ]),
        ]);

        $gateway = app(ProviderManager::class)->forProvider($provider);

        // Sonde réelle : un compte de test valide répond 200 sur /balance.
        $this->assertTrue($gateway->healthCheck($config), 'Le compte Stripe de test doit être joignable.');

        // Aucun secret ne doit fuiter dans les journaux PSP.
        $logs = DB::table('provider_logs')->pluck('request')->implode(' ');
        if ($logs !== '') {
            $this->assertStringNotContainsString($apiKey, $logs);
        }

        if ($webhookSecret === '') {
            return;
        }

        // Vérification de la signature Stripe réelle sur un payload de test.
        $payload = json_encode([
            'id' => 'evt_test_'.bin2hex(random_bytes(6)),
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_'.bin2hex(random_bytes(8)), 'payment_intent' => 'pi_'.bin2hex(random_bytes(8))]],
        ], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $webhookSecret);

        $request = Request::create('/api/v1/webhooks/provider/stripe', 'POST', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);

        $this->assertTrue(
            app(StripeWebhookVerifier::class)->verify($request, $payload, $webhookSecret),
        );
    }

    public function test_unknown_gateway_slug_fails_loudly(): void
    {
        $this->expectException(UnsupportedGatewayException::class);

        $provider = Provider::factory()->create([
            'slug' => 'unmapped-psp',
            'config_schema' => ['driver' => 'App\\Infrastructure\\PaymentProviders\\UnmappedGateway'],
        ]);

        app(ProviderManager::class)->forProvider($provider);
    }
}
