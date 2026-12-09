<?php

namespace Tests\Feature;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Webhook\Models\ProviderWebhook;
use App\Shared\Enums\PaymentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class IncomingWebhookSecurityTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private Provider $provider;

    private Provider $stripe;

    private string $secretA = 'whsec_company_a_0123456789abcdef0123456789';

    private string $secretB = 'whsec_company_b_0123456789abcdef0123456789';

    private string $stripeSecret = 'whsec_stripe_0123456789abcdef0123456789abcd';

    protected function setUp(): void
    {
        parent::setUp();

        config(['payhub.webhooks.allow_unsigned_fake' => false]);

        $this->companyA = Company::factory()->create();
        $this->companyB = Company::factory()->create();

        $this->provider = Provider::factory()->create(['name' => 'Mobile Money', 'slug' => 'mobile-money']);
        $this->stripe = Provider::factory()->create(['name' => 'Stripe', 'slug' => 'stripe']);
        Provider::factory()->create(['name' => 'Fake', 'slug' => 'fake']);

        CompanyProvider::factory()->create([
            'company_id' => $this->companyA->id,
            'provider_id' => $this->provider->id,
            'credentials' => ['webhook_secret' => $this->secretA],
        ]);
        CompanyProvider::factory()->create([
            'company_id' => $this->companyB->id,
            'provider_id' => $this->provider->id,
            'credentials' => ['webhook_secret' => $this->secretB],
        ]);
        CompanyProvider::factory()->create([
            'company_id' => $this->companyA->id,
            'provider_id' => $this->stripe->id,
            'credentials' => ['webhook_secret' => $this->stripeSecret],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function hmacHeaders(string $raw, string $secret, ?int $timestamp = null): array
    {
        $ts = (string) ($timestamp ?? now()->getTimestamp());
        $signature = hash_hmac('sha256', $ts.'.'.$raw, $secret);

        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256='.$signature,
        ];
    }

    private function postRaw(string $slug, array $payload, array $headers = []): TestResponse
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call(
            'POST',
            '/api/v1/webhooks/provider/'.$slug,
            [],
            [],
            [],
            $this->transformHeadersToServerVars(array_merge(['CONTENT_TYPE' => 'application/json'], $headers)),
            $raw
        );
    }

    private function makePayment(Company $company, Provider $provider, string $status = PaymentStatus::PENDING->value): Payment
    {
        return Payment::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'status' => $status,
        ]);
    }

    public function test_unknown_provider_returns_404(): void
    {
        $this->postRaw('psp-inexistant', ['event' => 'payment.succeeded'])->assertNotFound();
    }

    public function test_unsigned_webhook_is_rejected_401_even_for_fake_driver(): void
    {
        $payment = $this->makePayment($this->companyA, $this->provider);

        $this->postRaw('mobile-money', ['event' => 'payment.succeeded', 'payment_id' => $payment->id])
            ->assertUnauthorized();

        // Le driver fake ne contourne JAMAIS la signature hors environnement local explicite.
        config(['payhub.webhooks.allow_unsigned_fake' => true]);
        $this->postRaw('fake', ['event' => 'payment.succeeded', 'company_id' => $this->companyA->id])
            ->assertUnauthorized();

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(0, ProviderWebhook::withoutTenancy()->count());
    }

    public function test_invalid_signature_and_unconfigured_secret_are_rejected_401(): void
    {
        $payment = $this->makePayment($this->companyA, $this->provider);
        $payload = ['event' => 'payment.succeeded', 'payment_id' => $payment->id];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $ts = (string) now()->getTimestamp();

        $this->postRaw('mobile-money', $payload, [
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256='.str_repeat('0', 64),
        ])->assertUnauthorized();

        // Signature calculée avec un secret inconnu : refusée.
        $this->postRaw('mobile-money', $payload, $this->hmacHeaders($raw, 'whsec_inconnu'))->assertUnauthorized();

        // Timestamp manquant : refusé.
        $this->postRaw('mobile-money', $payload, [
            'HTTP_X_WEBHOOK_SIGNATURE' => 'sha256='.hash_hmac('sha256', $raw, $this->secretA),
        ])->assertUnauthorized();

        // Corps altéré après signature : refusé.
        $headers = $this->hmacHeaders($raw, $this->secretA);
        $this->call('POST', '/api/v1/webhooks/provider/mobile-money', [], [], [],
            $this->transformHeadersToServerVars($headers),
            json_encode(['event' => 'payment.succeeded', 'payment_id' => $payment->id, 'amount' => 1])
        )->assertUnauthorized();

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
    }

    public function test_stale_or_future_timestamp_beyond_tolerance_is_rejected_401(): void
    {
        $payment = $this->makePayment($this->companyA, $this->provider);
        $payload = ['event' => 'payment.succeeded', 'payment_id' => $payment->id];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        $now = now()->getTimestamp();

        // -360 secondes (hors fenêtre ±300 s, marge anti-flakiness horloge CI)
        $this->postRaw('mobile-money', $payload, $this->hmacHeaders($raw, $this->secretA, $now - 360))
            ->assertUnauthorized();

        // +360 secondes (horloge future hors tolérance)
        $this->postRaw('mobile-money', $payload, $this->hmacHeaders($raw, $this->secretA, $now + 360))
            ->assertUnauthorized();

        // Timestamp non numérique
        $ts = 'not-a-timestamp';
        $this->postRaw('mobile-money', $payload, [
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$raw, $this->secretA),
        ])->assertUnauthorized();

        // -240 secondes : accepté (dans la fenêtre).
        $this->postRaw('mobile-money', $payload, $this->hmacHeaders($raw, $this->secretA, $now - 240))
            ->assertOk();
        $this->assertSame(PaymentStatus::SUCCESS, $payment->fresh()->status);
    }

    public function test_valid_signature_from_company_b_cannot_target_company_a_resources(): void
    {
        $paymentA = $this->makePayment($this->companyA, $this->provider);

        // B signe valablement avec SON secret, mais déclare company_id = A → 403.
        $payloadCompany = ['event' => 'payment.succeeded', 'company_id' => $this->companyA->id];
        $raw = json_encode($payloadCompany, JSON_THROW_ON_ERROR);
        $this->postRaw('mobile-money', $payloadCompany, $this->hmacHeaders($raw, $this->secretB))
            ->assertForbidden();

        // B signe valablement avec SON secret, mais cible payment_id de A → 403.
        $payloadPayment = ['event' => 'payment.succeeded', 'payment_id' => $paymentA->id];
        $raw = json_encode($payloadPayment, JSON_THROW_ON_ERROR);
        $this->postRaw('mobile-money', $payloadPayment, $this->hmacHeaders($raw, $this->secretB))
            ->assertForbidden();

        // A signe pour le PSP mobile-money mais cible un paiement initié via Stripe → 403.
        $stripePayment = $this->makePayment($this->companyA, $this->stripe);
        $payloadWrongPsp = ['event' => 'payment.succeeded', 'payment_id' => $stripePayment->id];
        $raw = json_encode($payloadWrongPsp, JSON_THROW_ON_ERROR);
        $this->postRaw('mobile-money', $payloadWrongPsp, $this->hmacHeaders($raw, $this->secretA))
            ->assertForbidden();

        // Paiement inexistant → 404.
        $payloadMissing = ['event' => 'payment.succeeded', 'payment_id' => 999999];
        $raw = json_encode($payloadMissing, JSON_THROW_ON_ERROR);
        $this->postRaw('mobile-money', $payloadMissing, $this->hmacHeaders($raw, $this->secretA))
            ->assertNotFound();

        $this->assertSame(PaymentStatus::PENDING, $paymentA->fresh()->status);
        $this->assertSame(PaymentStatus::PENDING, $stripePayment->fresh()->status);
        $this->assertSame(0, ProviderWebhook::withoutTenancy()->count());
    }

    public function test_suspended_company_webhook_is_rejected_403(): void
    {
        $suspended = Company::factory()->suspended()->create();
        CompanyProvider::factory()->create([
            'company_id' => $suspended->id,
            'provider_id' => $this->provider->id,
            'credentials' => ['webhook_secret' => 'whsec_suspended_company_secret_0123456'],
        ]);

        $payload = ['event' => 'payment.succeeded', 'company_id' => $suspended->id];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        $this->postRaw('mobile-money', $payload, $this->hmacHeaders($raw, 'whsec_suspended_company_secret_0123456'))
            ->assertForbidden();
    }

    public function test_valid_hmac_transitions_payment_and_deduplicates_replays_idempotently(): void
    {
        $payment = $this->makePayment($this->companyA, $this->provider);
        $payload = [
            'event_id' => 'evt_mm_0001',
            'event' => 'payment.succeeded',
            'payment_id' => $payment->id,
            'payload' => ['transaction_id' => 'MM_TXN_98765'],
        ];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $headers = $this->hmacHeaders($raw, $this->secretA);

        $first = $this->postRaw('mobile-money', $payload, $headers)->assertOk();
        $this->assertFalse($first->json('data.duplicate'));

        $payment->refresh();
        $this->assertSame(PaymentStatus::SUCCESS, $payment->status);
        $this->assertSame('MM_TXN_98765', $payment->provider_transaction_id);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame(1, $payment->statusHistories()->count());

        $stored = ProviderWebhook::withoutTenancy()->sole();
        $this->assertSame($this->companyA->id, $stored->company_id);
        $this->assertSame('evt_mm_0001', $stored->external_event_id);
        $this->assertNotNull($stored->signature_verified_at);
        $this->assertNotNull($stored->processed_at);

        // Rejeu à l'identique (même event_id) : 200 idempotent, aucune 2e transition ni 2e ligne.
        $replay = $this->postRaw('mobile-money', $payload, $headers)->assertOk();
        $this->assertTrue($replay->json('data.duplicate'));
        $this->assertSame($stored->id, $replay->json('data.id'));
        $this->assertSame(1, ProviderWebhook::withoutTenancy()->count());
        $this->assertSame(1, $payment->statusHistories()->count());

        // Même événement applicatif mais nouvel event_id : enregistré séparément sans transition invalide.
        $secondEvent = array_merge($payload, ['event_id' => 'evt_mm_0002']);
        $raw2 = json_encode($secondEvent, JSON_THROW_ON_ERROR);
        $this->postRaw('mobile-money', $secondEvent, $this->hmacHeaders($raw2, $this->secretA))->assertOk();
        $this->assertSame(2, ProviderWebhook::withoutTenancy()->count());
        $this->assertSame(1, $payment->statusHistories()->count());
    }

    public function test_payload_without_event_id_falls_back_to_deterministic_body_hash(): void
    {
        $payment = $this->makePayment($this->companyA, $this->provider);
        $payload = ['event' => 'payment.failed', 'payment_id' => $payment->id];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $headers = $this->hmacHeaders($raw, $this->secretA);

        $this->postRaw('mobile-money', $payload, $headers)->assertOk();
        $this->postRaw('mobile-money', $payload, $headers)->assertOk()->assertJsonPath('data.duplicate', true);

        $this->assertSame(1, ProviderWebhook::withoutTenancy()->count());
        $this->assertStringStartsWith('sha256:', ProviderWebhook::withoutTenancy()->sole()->external_event_id);
        $this->assertSame(PaymentStatus::FAILED, $payment->fresh()->status);
    }

    public function test_stripe_signature_format_and_nested_metadata_are_supported(): void
    {
        $payment = $this->makePayment($this->companyA, $this->stripe, PaymentStatus::PROCESSING->value);
        $payload = [
            'id' => 'evt_stripe_123',
            'type' => 'payment_intent.succeeded',
            'data' => [
                'object' => [
                    'id' => 'pi_stripe_abc',
                    'metadata' => ['payment_id' => (string) $payment->id],
                ],
            ],
        ];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $ts = (string) now()->getTimestamp();
        $sig = hash_hmac('sha256', $ts.'.'.$raw, $this->stripeSecret);

        // Mauvaise v1 Stripe → 401.
        $this->postRaw('stripe', $payload, [
            'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1=".str_repeat('f', 64),
        ])->assertUnauthorized();

        // Bonne signature Stripe → 200 + normalisation payment_intent.succeeded → payment.succeeded.
        $this->postRaw('stripe', $payload, [
            'HTTP_STRIPE_SIGNATURE' => "t={$ts},v1={$sig}",
        ])->assertOk()->assertJsonPath('data.duplicate', false);

        $this->assertSame(PaymentStatus::SUCCESS, $payment->fresh()->status);
        $stored = ProviderWebhook::withoutTenancy()->sole();
        $this->assertSame('payment.succeeded', $stored->event);
        $this->assertSame('evt_stripe_123', $stored->external_event_id);
        $this->assertSame($this->companyA->id, $stored->company_id);
    }
}
