<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Exceptions\InvalidWebhookSignatureException;
use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Models\ProviderLog;
use App\Domain\Refund\Models\Refund;
use App\Domain\Webhook\Support\TimestampedHmacSignature;
use App\Infrastructure\PaymentProviders\Fake\FakeGateway;
use App\Infrastructure\PaymentProviders\Lumicash\LumicashGateway;
use App\Infrastructure\PaymentProviders\OrangeMoney\OrangeMoneyGateway;
use App\Infrastructure\PaymentProviders\Stripe\StripeGateway;
use App\Infrastructure\PaymentProviders\Support\SecretRedactor;
use App\Shared\Database\Transactions;
use App\Shared\DTO\InitiationResult;
use App\Shared\DTO\RefundResult;
use App\Shared\Enums\PaymentStatus;
use Database\Seeders\ProviderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class PaymentGatewayDriversTest extends TestCase
{
    use RefreshDatabase;

    private const STRIPE_SK = 'sk_test_51PayHubSecretKeyForUnitTestsOnly123456';

    private const STRIPE_WHSEC = 'whsec_StripeUnitTestWebhookSecret0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        (new ProviderSeeder)->run();
    }

    // ── Signature horodatée partagée & masquage de secrets ──────────────────

    public function test_timestamped_hmac_signature_accepts_valid_within_tolerance_and_rejects_tampering_and_staleness(): void
    {
        $now = 1_800_000_000;
        $secret = 'whsec_shared_secret_0123456789';
        $body = '{"id":"evt_1","type":"payment.succeeded"}';

        $header = TimestampedHmacSignature::sign($body, $secret, $now);
        $this->assertMatchesRegularExpression('/^t=1800000000,v1=[0-9a-f]{64}$/', $header);

        $this->assertTrue(TimestampedHmacSignature::verify($body, $secret, $header, 300, $now + 300));
        $this->assertTrue(TimestampedHmacSignature::verify($body, $secret, $header, 300, $now - 300));
        $this->assertFalse(TimestampedHmacSignature::verify($body, $secret, $header, 300, $now + 301), 'Au-delà de +300 s.');
        $this->assertFalse(TimestampedHmacSignature::verify($body, $secret, $header, 300, $now - 301), 'Horloge future au-delà de 300 s.');
        $this->assertFalse(TimestampedHmacSignature::verify($body.' ', $secret, $header, 300, $now), 'Corps altéré.');
        $this->assertFalse(TimestampedHmacSignature::verify($body, 'whsec_other_secret_9876543210', $header, 300, $now));
        $this->assertFalse(TimestampedHmacSignature::verify($body, '', $header, 300, $now));
        $this->assertFalse(TimestampedHmacSignature::verify($body, $secret, null, 300, $now));
        $this->assertFalse(TimestampedHmacSignature::verify($body, $secret, 't=abc,v1=zz', 300, $now));

        // Rotation Stripe : plusieurs v1 dans le même en-tête, une seule valide suffit.
        $mac = substr($header, strpos($header, 'v1=') + 3);
        $multi = "t={$now},v1=".str_repeat('0', 64).",v1={$mac}";
        $this->assertTrue(TimestampedHmacSignature::verify($body, $secret, $multi, 300, $now));
    }

    public function test_secret_redactor_masks_keys_tokens_nested_values_and_truncates(): void
    {
        $input = [
            'api_key' => self::STRIPE_SK,
            'Authorization' => 'Bearer '.self::STRIPE_SK,
            'nested' => [
                'webhook_secret' => self::STRIPE_WHSEC,
                'note' => 'Token '.('sk'.'_live_'.'abcdefghijklmnop').' reçu',
                'amount' => 5_000,
            ],
        ];

        $redacted = SecretRedactor::data($input, [self::STRIPE_WHSEC]);
        $this->assertSame(SecretRedactor::PLACEHOLDER, $redacted['api_key']);
        $this->assertSame(SecretRedactor::PLACEHOLDER, $redacted['Authorization']);
        $this->assertSame(SecretRedactor::PLACEHOLDER, $redacted['nested']['webhook_secret']);
        $this->assertSame(5_000, $redacted['nested']['amount']);
        $this->assertStringNotContainsString('abcdefghijklmnop', (string) json_encode($redacted));

        $headers = SecretRedactor::headers(['Stripe-Version' => '2024-06-20', 'Authorization' => 'Bearer '.self::STRIPE_SK]);
        $this->assertSame('2024-06-20', $headers['Stripe-Version']);
        $this->assertSame(SecretRedactor::PLACEHOLDER, $headers['Authorization']);

        $this->assertSame('abc', SecretRedactor::truncate('abc', 10));
        $this->assertSame('abcde…[tronqué]', SecretRedactor::truncate('abcdefgh', 5));
    }

    // ── Driver Fake ─────────────────────────────────────────────────────────

    public function test_fake_gateway_covers_delay_success_refund_failure_and_production_guard(): void
    {
        [$config, $payment] = $this->fakeContext();
        $gateway = new FakeGateway;

        // Délai simulé de 60 s : avant not_before → pending ; après → succeeded.
        $payment->update(['metadata' => ['fake_simulation' => ['outcome' => 'succeeded', 'delay_seconds' => 60]]]);
        $init = $gateway->initiate($payment->refresh(), $config);
        $this->assertSame(InitiationResult::STATUS_PENDING, $init->status);
        $this->assertStringStartsWith('fake_txn_', $init->providerTransactionId);
        $this->assertNotNull($init->ussdCode);

        $payment->update(['provider_transaction_id' => $init->providerTransactionId]);
        $payment->update(['metadata' => array_merge((array) $payment->refresh()->metadata, [
            '_provider' => $init->providerData,
        ])]);

        $this->assertSame('pending', $gateway->fetchStatus($payment->refresh(), $config)->status);
        $this->travel(61)->seconds();
        $status = $gateway->fetchStatus($payment->refresh(), $config);
        $this->assertSame('succeeded', $status->status);
        $this->assertSame(10_000, $status->amount);

        // Timeout simulé → PaymentProviderException indéterminée.
        $payment->update(['metadata' => ['fake_simulation' => ['outcome' => 'timeout']]]);
        try {
            $gateway->initiate($payment->refresh(), $config);
            $this->fail('Timeout simulé attendu.');
        } catch (PaymentProviderException $e) {
            $this->assertTrue($e->isIndeterminate());
        }

        // Remboursement simulé refusé.
        $payment->update([
            'status' => PaymentStatus::REFUND_PENDING->value,
            'metadata' => ['fake_simulation' => ['refund_outcome' => 'failed']],
        ]);
        $refund = $this->makeRefund($payment);
        $failed = $gateway->refund($payment->refresh(), $refund, $config);
        $this->assertSame(RefundResult::STATUS_FAILED, $failed->status);

        // Remboursement réussi cumulatif.
        $payment->update(['metadata' => ['fake_simulation' => ['refund_outcome' => 'succeeded']]]);
        $ok = $gateway->refund($payment->refresh(), $refund, $config);
        $this->assertSame(RefundResult::STATUS_SUCCEEDED, $ok->status);
        $this->assertSame(4_000, $ok->providerData['fake_amount_refunded']);
        $this->assertTrue($gateway->healthCheck($config));

        // Bloqué en production sans opt-in explicite.
        $this->app['env'] = 'production';
        try {
            $gateway->initiate($payment->refresh(), $config);
            $this->fail('Driver fake interdit en production sans opt-in.');
        } catch (PaymentProviderException $e) {
            $this->assertSame(403, $e->httpCode);
            $this->assertFalse($e->isIndeterminate());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_psp_calls_inside_an_applicative_sql_transaction_are_forbidden_even_under_refresh_database(): void
    {
        Http::fake(['*' => Http::response(['available' => true], 200)]);
        [$config, $payment] = $this->stripeContext();
        $gateway = new StripeGateway;

        // Sous RefreshDatabase, transactionLevel() === 1 (harnais) : hors tx applicative → autorisé.
        $this->assertTrue($gateway->healthCheck($config));
        Transactions::assertNoneOpen('test-hors-tx');

        // Dès qu'une transaction APPLICATIVE est ouverte (niveau 2) → LogicException immédiate, zéro appel HTTP.
        Http::assertSentCount(1);

        try {
            Transactions::run(function () use ($gateway, $config, $payment): void {
                Transactions::assertNoneOpen('test-en-tx');
                $gateway->initiate($payment, $config);
            });
            $this->fail('LogicException attendue dans une transaction applicative.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('interdit dans une transaction SQL ouverte', $e->getMessage());
        }

        try {
            DB::transaction(fn () => $gateway->healthCheck($config));
            $this->fail('LogicException attendue pour healthCheck dans une transaction.');
        } catch (LogicException) {
            // attendu
        }

        Http::assertSentCount(1, 'Seul le healthCheck hors transaction a pu partir sur le réseau.');
    }

    // ── Driver Stripe REST (Http::fake) ─────────────────────────────────────

    public function test_stripe_checkout_flow_masks_secrets_in_logs_and_reconciles_and_refunds(): void
    {
        [$config, $payment] = $this->stripeContext();

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_123',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
                'payment_intent' => 'pi_test_123',
            ], 200),
            'https://api.stripe.com/v1/checkout/sessions/cs_test_123' => Http::response([
                'id' => 'cs_test_123',
                'status' => 'complete',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_test_123',
                'amount_total' => 5_000,
                'currency' => 'usd',
            ], 200),
            'https://api.stripe.com/v1/refunds' => Http::response([
                'id' => 're_test_123',
                'status' => 'succeeded',
                'amount' => 2_000,
                'currency' => 'usd',
            ], 200),
            'https://api.stripe.com/v1/balance' => Http::response(['object' => 'balance', 'available' => []], 200),
        ]);

        $gateway = new StripeGateway;
        $init = $gateway->initiate($payment, $config);

        $this->assertSame('cs_test_123', $init->providerTransactionId);
        $this->assertSame(InitiationResult::STATUS_PENDING, $init->status);
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_123', $init->paymentUrl);
        $this->assertSame('redirect', $init->action()['type']);

        Http::assertSent(function (ClientRequest $request) use ($payment): bool {
            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $request->hasHeader('Authorization', 'Bearer '.self::STRIPE_SK)
                && $request->hasHeader('Idempotency-Key', 'initiate-'.$payment->uuid)
                && $request->hasHeader('Stripe-Version', '2024-06-20')
                && str_contains($request->body(), 'client_reference_id=');
        });

        $payment->update([
            'provider_transaction_id' => 'cs_test_123',
            'metadata' => ['_provider' => $init->providerData],
        ]);

        $log = ProviderLog::withoutTenancy()->where('operation', 'create_checkout_session')->sole();
        $serializedLog = (string) json_encode(['request' => $log->request, 'response' => $log->response]);
        $this->assertStringNotContainsString(self::STRIPE_SK, $serializedLog);
        $this->assertStringNotContainsString(self::STRIPE_WHSEC, $serializedLog);

        $status = $gateway->fetchStatus($payment->refresh(), $config);
        $this->assertSame('succeeded', $status->status);
        $this->assertSame('pi_test_123', $status->providerTransactionId);
        $this->assertSame(5_000, $status->amount);
        $this->assertSame('USD', $status->currency);

        // Remboursement sur un paiement cs_ : résout d'abord le PaymentIntent pi_ associé.
        $refund = $this->makeRefund($payment->refresh(), 2_000);
        $refundResult = $gateway->refund($payment->refresh(), $refund, $config);
        $this->assertSame(RefundResult::STATUS_SUCCEEDED, $refundResult->status);
        $this->assertSame('re_test_123', $refundResult->providerRefundId);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.stripe.com/v1/refunds'
            && $request->hasHeader('Idempotency-Key', 'refund-'.$refund->uuid)
            && str_contains($request->body(), 'payment_intent=pi_test_123'));

        $this->assertTrue($gateway->healthCheck($config));
    }

    public function test_stripe_payment_intent_flow_errors_and_key_environment_guards(): void
    {
        [$config, $payment] = $this->stripeContext(['flow' => 'payment_intent']);
        $gateway = new StripeGateway;

        // Une seule closure séquentielle : plusieurs Http::fake() sur la même URL ne remplacent pas le 1er stub.
        $responses = [
            fn () => Http::response([
                'id' => 'pi_unit_1',
                'status' => 'requires_confirmation',
                'client_secret' => 'pi_unit_1_secret_abc',
            ], 200),
            fn () => Http::response(['error' => ['message' => 'boom']], 500),
            fn () => Http::response(['error' => ['message' => 'Your card was declined.', 'code' => 'card_declined']], 402),
            fn () => throw new ConnectionException('cURL 28 timeout'),
        ];
        $step = 0;
        Http::fake(function (ClientRequest $request) use (&$step, $responses): mixed {
            $this->assertSame('https://api.stripe.com/v1/payment_intents', $request->url());

            return ($responses[$step++])();
        });

        $init = $gateway->initiate($payment, $config);
        $this->assertSame(InitiationResult::STATUS_PROCESSING, $init->status);
        $this->assertSame('client_secret', $init->action()['type']);
        $this->assertSame('pi_unit_1_secret_abc', $init->clientSecret);

        // 5xx → indéterminé (le paiement doit rester processing, jamais failed).
        try {
            $gateway->initiate($payment, $config);
            $this->fail('500 Stripe attendue.');
        } catch (PaymentProviderException $e) {
            $this->assertTrue($e->isIndeterminate());
        }

        // 402 carte refusée → rejet définitif.
        try {
            $gateway->initiate($payment, $config);
            $this->fail('402 Stripe attendue.');
        } catch (PaymentProviderException $e) {
            $this->assertFalse($e->isIndeterminate());
            $this->assertSame(402, $e->httpCode);
        }

        // Exception de connexion / timeout → indéterminé.
        try {
            $gateway->initiate($payment, $config);
            $this->fail('ConnectionException attendue.');
        } catch (PaymentProviderException $e) {
            $this->assertTrue($e->isIndeterminate());
        }

        $this->assertSame(4, $step);

        // Clé live interdite en sandbox (et inversement) sans aucun appel réseau.
        // Clé live factice assemblée à l'exécution : aucune chaîne de type secret n'est commitée.
        $forbiddenLiveKey = 'sk'.'_live_'.str_repeat('Forbidden', 3);
        $config->updateCredentials(['api_key' => $forbiddenLiveKey, 'webhook_secret' => self::STRIPE_WHSEC]);
        $this->expectException(ValidationException::class);
        $gateway->initiate($payment, $config->refresh());
    }

    public function test_stripe_webhook_parsing_normalizes_events_and_enforces_300s_tolerance(): void
    {
        [$config, $payment] = $this->stripeContext();
        $gateway = new StripeGateway;

        $payload = [
            'id' => 'evt_checkout_1',
            'type' => 'checkout.session.completed',
            'created' => now()->getTimestamp(),
            'data' => ['object' => [
                'id' => 'cs_test_webhook',
                'payment_intent' => 'pi_test_webhook',
                'amount_total' => 5_000,
                'currency' => 'usd',
                'metadata' => ['payment_id' => (string) $payment->id, 'payment_reference' => $payment->reference],
            ]],
        ];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $ts = now()->getTimestamp();
        $sig = 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$raw, self::STRIPE_WHSEC);

        $request = Request::create('/api/v1/webhooks/provider/stripe', 'POST', content: $raw);
        $request->headers->set('Stripe-Signature', $sig);
        $request->attributes->set('payhub_webhook_company_provider', $config);

        $event = $gateway->parseAndVerifyWebhook($request);
        $this->assertSame('payment.succeeded', $event->type);
        $this->assertSame('evt_checkout_1', $event->eventId);
        $this->assertSame((int) $payment->id, $event->paymentId);
        $this->assertSame('pi_test_webhook', $event->providerTransactionId);
        $this->assertSame(5_000, $event->amount);
        $this->assertSame('USD', $event->currency);

        // Horodatage expiré (> 300 s) → InvalidWebhookSignatureException.
        $staleTs = now()->subSeconds(400)->getTimestamp();
        $staleRequest = Request::create('/api/v1/webhooks/provider/stripe', 'POST', content: $raw);
        $staleRequest->headers->set('Stripe-Signature', 't='.$staleTs.',v1='.hash_hmac('sha256', $staleTs.'.'.$raw, self::STRIPE_WHSEC));
        $staleRequest->attributes->set('payhub_webhook_company_provider', $config);

        $this->expectException(InvalidWebhookSignatureException::class);
        $gateway->parseAndVerifyWebhook($staleRequest);
    }

    public function test_orange_money_and_lumicash_refuse_explicitly_until_partner_credentials_exist(): void
    {
        [$config, $payment] = $this->fakeContext();

        foreach ([new OrangeMoneyGateway, new LumicashGateway] as $gateway) {
            try {
                $gateway->initiate($payment, $config);
                $this->fail('503 attendue pour '.$gateway->slug());
            } catch (PaymentProviderException $e) {
                $this->assertSame(503, $e->httpCode);
                $this->assertFalse($e->isIndeterminate());
            }

            $this->assertFalse($gateway->healthCheck($config));
        }
    }

    // ── Helpers ─────────────────────────────────────────────────────────────

    /**
     * @return array{0: CompanyProvider, 1: Payment}
     */
    private function fakeContext(): array
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $provider = Provider::where('slug', 'fake')->firstOrFail();
        $config = CompanyProvider::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'mode' => 'sandbox',
            'credentials' => ['webhook_secret' => 'whsec_fake_unit_0123456789'],
        ]);

        $payment = Payment::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'amount' => 10_000,
            'fee' => 250,
            'net_amount' => 9_750,
            'currency' => 'BIF',
            'status' => PaymentStatus::PENDING->value,
        ]);

        return [$config, $payment];
    }

    /**
     * @param  array<string, mixed>  $extraCredentials
     * @return array{0: CompanyProvider, 1: Payment}
     */
    private function stripeContext(array $extraCredentials = []): array
    {
        $company = Company::factory()->create(['default_currency' => 'USD']);
        $provider = Provider::where('slug', 'stripe')->firstOrFail();
        $config = CompanyProvider::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'mode' => 'sandbox',
            'credentials' => array_merge([
                'api_key' => self::STRIPE_SK,
                'webhook_secret' => self::STRIPE_WHSEC,
            ], $extraCredentials),
        ]);

        $payment = Payment::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'uuid' => (string) Str::uuid(),
            'amount' => 5_000,
            'fee' => 155,
            'net_amount' => 4_845,
            'currency' => 'USD',
            'status' => PaymentStatus::PENDING->value,
            'redirect_url' => 'https://shop.example.test/success',
            'callback_url' => 'https://shop.example.test/cancel',
        ]);

        return [$config, $payment];
    }

    private function makeRefund(Payment $payment, int $amount = 4_000): Refund
    {
        return Refund::withoutTenancy()->create([
            'uuid' => (string) Str::uuid(),
            'payment_id' => (int) $payment->id,
            'reference' => 'ref_UNIT_'.Str::upper(Str::random(6)),
            'amount' => $amount,
            'currency' => (string) $payment->currency,
            'status' => 'processing',
        ]);
    }
}
