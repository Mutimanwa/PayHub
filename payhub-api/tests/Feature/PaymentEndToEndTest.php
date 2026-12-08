<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\LedgerAccount;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Models\ProviderLog;
use App\Domain\Refund\Models\Refund;
use App\Domain\Refund\Services\RefundService;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use App\Domain\Webhook\Models\ProviderWebhook;
use App\Domain\Webhook\Support\TimestampedHmacSignature;
use App\Infrastructure\PaymentProviders\Fake\FakeGateway;
use App\Shared\Enums\CompanyStatus;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\RefundStatus;
use App\Shared\Enums\WebhookStatus;
use Database\Seeders\ProviderSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * DoD M3 — Parcours marchand de bout en bout entièrement reproductible en SQLite/MySQL
 * sans réseau externe (driver `fake` + signatures HMAC réelles).
 */
class PaymentEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private const PSP_WEBHOOK_SECRET = 'whsec_e2e_fake_psp_secret_0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        (new RolePermissionSeeder)->run();
        (new ProviderSeeder)->run();
    }

    public function test_full_merchant_journey_from_onboarding_to_partial_and_total_refunds(): void
    {
        Mail::fake();
        /** @var list<array{body: string, headers: array<string, mixed>}> $sentWebhooks */
        $sentWebhooks = [];
        Http::fake(function (ClientRequest $request) use (&$sentWebhooks) {
            $sentWebhooks[] = ['body' => $request->body(), 'headers' => $request->headers()];

            return Http::response('{"ok":true}', 200);
        });

        // ── 1. Onboarding marchand + rôle merchant_owner ──────────────────────
        $this->postJson('/api/v1/auth/register', [
            'first_name' => 'Aline',
            'last_name' => 'Niyonzima',
            'email' => 'aline@boutique-e2e.test',
            'password' => 'MotDePasseSolide!2026',
            'password_confirmation' => 'MotDePasseSolide!2026',
            'company_name' => 'Boutique E2E Gitega',
            'company_email' => 'billing@boutique-e2e.test',
            'default_currency' => 'BIF',
            'country' => 'BI',
        ])->assertCreated();

        /** @var User $owner */
        $owner = User::where('email', 'aline@boutique-e2e.test')->firstOrFail();
        /** @var Company $company */
        $company = Company::withoutTenancy()->findOrFail((int) $owner->company_id);
        $this->assertSame(CompanyStatus::PENDING, $company->status);
        $this->assertDatabaseHas('company_users', [
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'role_id' => DB::table('roles')->where('name', 'merchant_owner')->value('id'),
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'aline@boutique-e2e.test',
            'password' => 'MotDePasseSolide!2026',
        ])->assertOk();
        $bearer = (string) $login->json('data.tokens.access_token');
        $this->assertNotSame('', $bearer);

        // ── 2. Génération pk_test_ / sk_test_ ─────────────────────────────────
        $keyResponse = $this->withToken($bearer)->postJson('/api/v1/api-keys', [
            'company_id' => $company->id,
            'name' => 'Intégration E2E',
            'environment' => 'sandbox',
            'permissions' => ['*'],
        ])->assertCreated();

        $publicKey = (string) $keyResponse->json('data.api_key.public_key');
        $secretKey = (string) $keyResponse->json('data.secret_key');
        $this->assertStringStartsWith('pk_test_', $publicKey);
        $this->assertStringStartsWith('sk_test_', $secretKey);

        // ── 3. Configuration du PSP fake + endpoint webhook marchand ──────────
        $fakeProvider = Provider::where('slug', 'fake')->firstOrFail();
        $this->withToken($bearer)->postJson("/api/v1/company/{$company->id}/providers", [
            'provider_id' => $fakeProvider->id,
            'mode' => 'sandbox',
            'is_default' => true,
            'credentials' => ['webhook_secret' => self::PSP_WEBHOOK_SECRET],
        ])->assertCreated();

        $endpointResponse = $this->withToken($bearer)->postJson("/api/v1/webhooks/endpoints/company/{$company->id}", [
            'url' => 'https://merchant.example.test/hooks/payhub',
            'environment' => 'sandbox',
            'events' => ['payment.succeeded', 'refund.succeeded'],
            'is_active' => true,
        ])->assertCreated();

        $merchantSecret = (string) $endpointResponse->json('data.secret');
        $this->assertStringStartsWith('whsec_', $merchantSecret);

        // ── 4. POST /api/v1/payments idempotent → pending/processing + URL/action
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $apiHeaders = ['X-PUBLIC-KEY' => $publicKey, 'X-SECRET-KEY' => $secretKey];
        $payload = [
            'amount' => 10_000,
            'currency' => 'BIF',
            'external_reference' => 'ORDER-E2E-001',
            'customer_name' => 'Jean Client',
            'customer_email' => 'jean.client@example.test',
            'metadata' => ['order_id' => 'ORDER-E2E-001'],
        ];

        $created = $this->withHeaders(array_merge($apiHeaders, ['Idempotency-Key' => 'idem-e2e-001']))
            ->postJson('/api/v1/payments', $payload)
            ->assertCreated()
            ->assertJsonPath('data.amount', 10_000)
            ->assertJsonPath('data.fee', 250) // 2,5 % + 0 BIF
            ->assertJsonPath('data.net_amount', 9_750)
            ->assertJsonPath('data.environment', 'sandbox');

        $this->assertContains($created->json('data.status'), ['pending', 'processing']);
        $this->assertNotEmpty($created->json('data.payment_url'));
        $this->assertSame('*144*1*10000#', $created->json('data.payment_action.ussd_code'));
        $this->assertNull($created->json('data.metadata._provider'), 'Les métadonnées internes _provider ne fuient pas.');

        $paymentId = (int) $created->json('data.id');
        $txnId = (string) $created->json('data.provider_transaction_id');
        $this->assertStringStartsWith('fake_txn_', $txnId);

        // Rejeu idempotent : 200 + en-tête Idempotent-Replay, même paiement, aucune 2e initiation PSP.
        $replay = $this->withHeaders(array_merge($apiHeaders, ['Idempotency-Key' => 'idem-e2e-001']))
            ->postJson('/api/v1/payments', $payload)
            ->assertOk()
            ->assertHeader('Idempotent-Replay', 'true')
            ->assertJsonPath('data.id', $paymentId)
            ->assertJsonPath('data.provider_transaction_id', $txnId);
        $this->assertNotNull($replay);
        $this->assertSame(1, Payment::withoutTenancy()->where('company_id', $company->id)->count());
        $this->assertSame(1, ProviderLog::withoutTenancy()->where('operation', 'initiate')->count());

        // Même clé, autre montant → 409.
        $this->withHeaders(array_merge($apiHeaders, ['Idempotency-Key' => 'idem-e2e-001']))
            ->postJson('/api/v1/payments', array_merge($payload, ['amount' => 10_001]))
            ->assertStatus(409);

        /** @var Payment $payment */
        $payment = Payment::withoutTenancy()->findOrFail($paymentId);

        // Signature PSP invalide → 401, paiement toujours non réglé.
        $badSigned = FakeGateway::buildSignedWebhook($payment, 'payment.succeeded', self::PSP_WEBHOOK_SECRET, validSignature: false);
        $this->postSignedWebhook('fake', $badSigned)->assertUnauthorized();
        $this->assertNotSame(PaymentStatus::SUCCESS, $payment->fresh()->status);

        // ── 5. Webhook signé → success → wallet net + ledger équilibré + webhook marchand v1
        $signed = FakeGateway::buildSignedWebhook($payment, 'payment.succeeded', self::PSP_WEBHOOK_SECRET);
        $this->postSignedWebhook('fake', $signed)
            ->assertOk()
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.status', 'processed');

        // Rejeu PSP à l'identique : idempotent, aucun double crédit.
        $this->postSignedWebhook('fake', $signed)
            ->assertOk()
            ->assertJsonPath('data.duplicate', true);

        $payment->refresh();
        $this->assertSame(PaymentStatus::SUCCESS, $payment->status);
        $this->assertNotNull($payment->paid_at);

        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->sole();
        $this->assertSame(9_750, (int) $wallet->balance);
        $this->assertSame(9_750, (int) $wallet->ledger_balance);
        $this->assertLedgerBalanced((int) $company->id, 10_000);

        $clearingCode = LedgerService::pspClearingCode((int) $fakeProvider->id);
        $this->assertSame(10_000, $this->accountDebit((int) $company->id, $clearingCode));
        $this->assertSame(9_750, $this->accountCredit((int) $company->id, LedgerService::merchantAvailableCode((int) $wallet->id)));
        $this->assertSame(250, $this->accountCredit((int) $company->id, LedgerService::GATEWAY_FEES_REVENUE));

        // Webhook sortant marchand `payment.succeeded` signé `t=…,v1=…`.
        $successDelivery = MerchantWebhookDelivery::withoutTenancy()
            ->where('company_id', $company->id)
            ->where('event', 'payment.succeeded')
            ->sole();
        $this->assertSame(WebhookStatus::DELIVERED, $successDelivery->status);
        $this->assertSame(200, $successDelivery->response_code);

        $successHook = $this->findSentWebhook($sentWebhooks, 'payment.succeeded');
        $this->assertValidMerchantSignature($successHook, $merchantSecret, 'payment.succeeded', (string) $successDelivery->uuid);
        $envelope = json_decode($successHook['body'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('payment.succeeded', $envelope['event']);
        $this->assertSame($payment->reference, $envelope['data']['payment']['reference']);
        $this->assertSame(9_750, $envelope['data']['payment']['net_amount']);

        // Emails essentiels : merchant_owner + reçu client.
        $this->assertDatabaseHas('notifications', [
            'company_id' => $company->id,
            'payment_id' => $payment->id,
            'type' => 'payment.succeeded',
            'recipient' => 'aline@boutique-e2e.test',
            'status' => 'delivered',
        ]);
        $this->assertDatabaseHas('notifications', [
            'company_id' => $company->id,
            'payment_id' => $payment->id,
            'type' => 'payment.succeeded',
            'recipient' => 'jean.client@example.test',
            'status' => 'delivered',
        ]);

        // ── 6. Remboursement partiel (4 000) puis total du reste (6 000) ──────
        $partial = $this->withHeaders($apiHeaders)->postJson("/api/v1/refunds/payment/{$payment->id}", [
            'amount' => 4_000,
            'reason' => 'Article défectueux',
            'process' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'success');

        $this->assertStringStartsWith('fake_re_', (string) $partial->json('data.provider_refund_id'));
        $wallet->refresh();
        $this->assertSame(5_750, (int) $wallet->balance);
        $this->assertSame(5_750, (int) $wallet->ledger_balance);
        $this->assertSame(PaymentStatus::REFUNDED, $payment->fresh()->status);
        $this->assertSame(6_000, app(RefundService::class)->getRefundableAmount($payment->fresh(), includeInFlight: true));

        // Sur-remboursement (7 000 > 6 000 restants) → 422, aucun mouvement.
        $this->withHeaders($apiHeaders)->postJson("/api/v1/refunds/payment/{$payment->id}", [
            'amount' => 7_000,
            'process' => true,
        ])->assertUnprocessable();
        $this->assertSame(5_750, (int) $wallet->fresh()->balance);

        // Solde du remboursement total restant : 6 000 ≤ 5 750 ? NON (frais 250 non récupérables)
        // → 422 InsufficientFundsException SANS dette implicite ni appel PSP !
        $refundLogsBefore = ProviderLog::withoutTenancy()->where('operation', 'refund')->count();
        $this->withHeaders($apiHeaders)->postJson("/api/v1/refunds/payment/{$payment->id}", [
            'amount' => 6_000,
            'process' => true,
        ])->assertUnprocessable();
        $this->assertSame($refundLogsBefore, ProviderLog::withoutTenancy()->where('operation', 'refund')->count(), 'Aucun appel PSP si solde insuffisant.');
        $this->assertSame(5_750, (int) $wallet->fresh()->balance);
        $this->assertSame(RefundStatus::PENDING, Refund::withoutTenancy()->where('payment_id', $payment->id)->where('amount', 6_000)->sole()->status);

        // Annulation de la demande non finançable, puis remboursement final finançable de 5 750.
        $blockedRefund = Refund::withoutTenancy()->where('payment_id', $payment->id)->where('amount', 6_000)->sole();
        $this->withHeaders($apiHeaders)->postJson("/api/v1/refunds/payment/{$payment->id}/{$blockedRefund->id}/cancel", [])
            ->assertOk();

        $this->withHeaders($apiHeaders)->postJson("/api/v1/refunds/payment/{$payment->id}", [
            'amount' => 5_750,
            'reason' => 'Remboursement final du solde disponible',
            'process' => true,
        ])->assertCreated()->assertJsonPath('data.status', 'success');

        $wallet->refresh();
        $this->assertSame(0, (int) $wallet->balance);
        $this->assertSame(0, (int) $wallet->ledger_balance);
        $this->assertSame(9_750, (int) Refund::withoutTenancy()->where('payment_id', $payment->id)->where('status', 'success')->sum('amount'));
        // 10 000 crédités + 4 000 + 5 750 remboursés = 19 750 débits = crédits.
        $this->assertLedgerBalanced((int) $company->id, 19_750);
        $this->assertSame(2, MerchantWebhookDelivery::withoutTenancy()->where('event', 'refund.succeeded')->where('status', 'delivered')->count());

        foreach ($sentWebhooks as $hook) {
            $event = $hook['headers']['X-PayHub-Event'][0] ?? '';
            $delivery = MerchantWebhookDelivery::withoutTenancy()->where('uuid', $hook['headers']['X-PayHub-Delivery'][0] ?? '')->sole();
            $this->assertValidMerchantSignature($hook, $merchantSecret, $event, (string) $delivery->uuid);
        }
    }

    public function test_async_database_queue_acknowledges_202_fast_then_worker_settles_payment(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        Mail::fake();
        config(['queue.default' => 'database']);

        [$company, $payment] = $this->makePendingFakePayment(25_000);

        $signed = FakeGateway::buildSignedWebhook($payment, 'payment.succeeded', self::PSP_WEBHOOK_SECRET);

        $start = hrtime(true);
        $this->postSignedWebhook('fake', $signed)
            ->assertStatus(202)
            ->assertJsonPath('data.duplicate', false)
            ->assertJsonPath('data.status', 'received');
        $elapsedMs = (hrtime(true) - $start) / 1_000_000;

        $this->assertLessThan(500.0, $elapsedMs, "La réception webhook doit répondre en < 500 ms ({$elapsedMs} ms).");
        $this->assertNotSame(PaymentStatus::SUCCESS, $payment->fresh()->status, 'Aucun règlement synchrone en file database.');
        $this->assertSame(1, DB::table('jobs')->where('queue', 'webhooks')->count());

        // Exécution réelle du worker sur la queue `webhooks`.
        Artisan::call('queue:work', ['--once' => true, '--queue' => 'webhooks', '--sleep' => 0]);

        $this->assertSame(PaymentStatus::SUCCESS, $payment->fresh()->status);
        $wallet = Wallet::withoutTenancy()->where('company_id', $company->id)->where('currency', 'BIF')->sole();
        $this->assertSame(24_375, (int) $wallet->balance); // 25 000 - 625 (2,5 %)
        $this->assertSame('processed', ProviderWebhook::withoutTenancy()->sole()->status);
    }

    public function test_simulate_webhook_artisan_command_settles_payment_without_http_server(): void
    {
        Http::fake(['*' => Http::response('ok', 200)]);
        Mail::fake();

        [, $payment] = $this->makePendingFakePayment(8_000);

        $this->artisan('payhub:simulate-webhook', [
            'payment' => $payment->reference,
            '--status' => 'success',
        ])->assertSuccessful();

        $this->assertSame(PaymentStatus::SUCCESS, $payment->fresh()->status);
        $this->assertSame(7_800, (int) Wallet::withoutTenancy()->where('company_id', $payment->company_id)->where('currency', 'BIF')->sole()->balance);

        // Signature volontairement invalide : échec, aucun effet de bord.
        [, $payment2] = $this->makePendingFakePayment(5_000);
        $this->artisan('payhub:simulate-webhook', [
            'payment' => (string) $payment2->id,
            '--status' => 'success',
            '--invalid-signature' => true,
        ])->assertFailed();
        $this->assertNotSame(PaymentStatus::SUCCESS, $payment2->fresh()->status);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /**
     * @return array{0: Company, 1: Payment}
     */
    private function makePendingFakePayment(int $amountMinor): array
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $fakeProvider = Provider::where('slug', 'fake')->firstOrFail();
        CompanyProvider::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $fakeProvider->id,
            'mode' => 'sandbox',
            'is_default' => true,
            'credentials' => ['webhook_secret' => self::PSP_WEBHOOK_SECRET],
        ]);

        $engine = app(PaymentEngineService::class);
        $payment = $engine->createPayment([
            'company_id' => $company->id,
            'amount' => $amountMinor,
            'currency' => 'BIF',
            'provider_id' => $fakeProvider->id,
        ]);
        $payment = $engine->processPayment($payment);

        return [$company, $payment];
    }

    /**
     * @param  array{raw: string, headers: array<string, string>}  $signed
     */
    private function postSignedWebhook(string $providerSlug, array $signed): TestResponse
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->call(
            'POST',
            '/api/v1/webhooks/provider/'.$providerSlug,
            [],
            [],
            [],
            $this->transformHeadersToServerVars($signed['headers']),
            $signed['raw'],
        );
    }

    private function assertLedgerBalanced(int $companyId, int $expectedTotal): void
    {
        $totals = LedgerEntry::withoutTenancy()
            ->where('company_id', $companyId)
            ->selectRaw('COALESCE(SUM(debit_minor), 0) as d, COALESCE(SUM(credit_minor), 0) as c')
            ->first();

        $this->assertSame($expectedTotal, (int) $totals->d, 'Total débits inattendu.');
        $this->assertSame($expectedTotal, (int) $totals->c, 'Partie double déséquilibrée (débits != crédits).');
    }

    private function accountDebit(int $companyId, string $accountCode): int
    {
        return (int) LedgerEntry::withoutTenancy()
            ->where('company_id', $companyId)
            ->whereIn('account_id', LedgerAccount::withoutTenancy()->where('code', $accountCode)->select('id'))
            ->sum('debit_minor');
    }

    private function accountCredit(int $companyId, string $accountCode): int
    {
        return (int) LedgerEntry::withoutTenancy()
            ->where('company_id', $companyId)
            ->whereIn('account_id', LedgerAccount::withoutTenancy()->where('code', $accountCode)->select('id'))
            ->sum('credit_minor');
    }

    /**
     * @param  list<array{body: string, headers: array<string, mixed>}>  $sent
     * @return array{body: string, headers: array<string, mixed>}
     */
    private function findSentWebhook(array $sent, string $event): array
    {
        foreach ($sent as $hook) {
            if (($hook['headers']['X-PayHub-Event'][0] ?? null) === $event) {
                return $hook;
            }
        }

        $this->fail("Aucun webhook sortant {$event} envoyé au marchand.");
    }

    /**
     * @param  array{body: string, headers: array<string, mixed>}  $hook
     */
    private function assertValidMerchantSignature(array $hook, string $secret, string $event, string $uuid): void
    {
        $signature = (string) ($hook['headers']['X-PayHub-Signature'][0] ?? '');
        $this->assertMatchesRegularExpression('/^t=\d+,v1=[0-9a-f]{64}$/', $signature);
        $this->assertTrue(
            TimestampedHmacSignature::verify($hook['body'], $secret, $signature, 300),
            'Signature X-PayHub-Signature v1 invalide sur le corps brut.'
        );
        $this->assertSame($event, $hook['headers']['X-PayHub-Event'][0] ?? null);
        $this->assertSame($uuid, $hook['headers']['X-PayHub-Delivery'][0] ?? null);
    }
}
