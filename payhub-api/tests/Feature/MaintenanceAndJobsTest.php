<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Jobs\DeliverMerchantWebhook;
use App\Application\Jobs\ProcessProviderWebhook;
use App\Application\Jobs\SendEmailNotification;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Merchant\Models\Company;
use App\Domain\Notification\Models\Notification;
use App\Domain\Payment\Models\Payment;
use App\Domain\PaymentIntent\Models\PaymentIntent;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Models\ProviderLog;
use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Models\ProviderWebhook;
use App\Domain\Webhook\Models\WebhookEvent;
use App\Domain\Webhook\Support\TimestampedHmacSignature;
use App\Infrastructure\PaymentProviders\Fake\FakeGateway;
use App\Shared\Enums\NotificationStatus;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\WebhookStatus;
use Database\Seeders\ProviderSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * M3 — Commandes d'exploitation (scheduler) et filet de sécurité des jobs.
 *
 * Couvre : purge par lots des journaux techniques, reprise des webhooks marchand/PSP et
 * des emails, livraison webhook signée (CAS, backoff, redaction), expiration et
 * réconciliation des paiements sans ouverture de transaction SQL autour du PSP.
 */
class MaintenanceAndJobsTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_maintenance_secret_0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        (new RolePermissionSeeder)->run();
        (new ProviderSeeder)->run();
    }

    /**
     * @return array{0: Company, 1: Provider, 2: CompanyProvider}
     */
    private function merchantWithFakeProvider(array $companyAttributes = []): array
    {
        $company = Company::factory()->create($companyAttributes + ['default_currency' => 'BIF']);
        $provider = Provider::where('slug', 'fake')->firstOrFail();
        $config = CompanyProvider::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'mode' => 'sandbox',
            'is_default' => true,
            'credentials' => ['webhook_secret' => self::WEBHOOK_SECRET],
        ]);

        return [$company, $provider, $config];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function paymentFor(Company $company, Provider $provider, array $attributes = []): Payment
    {
        return Payment::factory()->create($attributes + [
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'currency' => 'BIF',
            'amount' => 10_000,
            'fee' => 250,
            'net_amount' => 9_750,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    // payhub:cleanup-logs
    // ─────────────────────────────────────────────────────────────────────

    public function test_cleanup_logs_purges_technical_logs_in_batches_and_keeps_audit_trail(): void
    {
        $company = Company::factory()->create();
        $old = now()->subDays(120);
        $fresh = now()->subDays(2);

        foreach ([1, 2, 3, 4, 5] as $i) {
            DB::table('api_requests')->insert([
                'company_id' => $company->id,
                'method' => 'POST',
                'endpoint' => '/api/v1/payments',
                'response_code' => 201,
                'duration_ms' => 10 * $i,
                'created_at' => $old,
            ]);
        }
        DB::table('api_requests')->insert([
            'company_id' => $company->id,
            'method' => 'GET',
            'endpoint' => '/api/v1/wallets',
            'response_code' => 200,
            'duration_ms' => 4,
            'created_at' => $fresh,
        ]);

        $provider = Provider::where('slug', 'fake')->firstOrFail();
        foreach ([1, 2, 3] as $i) {
            DB::table('provider_logs')->insert([
                'provider_id' => $provider->id,
                'request' => json_encode(['i' => $i]),
                'response' => json_encode(['ok' => true]),
                'http_code' => 200,
                'duration_ms' => $i,
                'created_at' => $old,
            ]);
        }
        DB::table('provider_logs')->insert([
            'provider_id' => $provider->id,
            'request' => json_encode(['fresh' => true]),
            'http_code' => 200,
            'created_at' => $fresh,
        ]);

        DB::table('audit_logs')->insert([
            'company_id' => $company->id,
            'action' => 'payment.created',
            'resource_type' => 'payment',
            'created_at' => $old,
        ]);

        // Lot de 2 ⇒ plusieurs passes de suppression (5 lignes anciennes).
        $this->artisan('payhub:cleanup-logs', ['--days' => 90, '--chunk' => 2])
            ->expectsOutputToContain('5 journaux de requêtes API supprimés.')
            ->expectsOutputToContain('3 journaux fournisseurs supprimés.')
            ->assertSuccessful();

        $this->assertSame(1, DB::table('api_requests')->count());
        $this->assertSame(1, DB::table('provider_logs')->count());
        $this->assertDatabaseHas('api_requests', ['endpoint' => '/api/v1/wallets']);
        $this->assertDatabaseHas('provider_logs', ['http_code' => 200, 'duration_ms' => null]);

        // Journal d'audit append-only : jamais purgé.
        $this->assertSame(1, DB::table('audit_logs')->count());

        // `--days=1` purge les lignes vieilles de 2 jours mais épargne tout ce qui est récent.
        DB::table('api_requests')->insert([
            'company_id' => $company->id,
            'method' => 'GET',
            'endpoint' => '/api/v1/health',
            'response_code' => 200,
            'created_at' => now(),
        ]);
        $this->artisan('payhub:cleanup-logs', ['--days' => 1])->assertSuccessful();
        $this->assertSame(['/api/v1/health'], DB::table('api_requests')->pluck('endpoint')->all());
        $this->assertSame(0, DB::table('provider_logs')->count());
        $this->assertSame(1, DB::table('audit_logs')->count(), 'audit_logs reste append-only.');
    }

    // ─────────────────────────────────────────────────────────────────────
    // DeliverMerchantWebhook
    // ─────────────────────────────────────────────────────────────────────

    public function test_deliver_merchant_webhook_sends_signed_request_and_marks_delivery_delivered(): void
    {
        [$company, $provider, $config] = $this->merchantWithFakeProvider();
        $payment = $this->paymentFor($company, $provider);
        $endpoint = MerchantWebhookEndpoint::create([
            'company_id' => $company->id,
            'url' => 'https://merchant.example.test/hooks/payhub',
            'secret' => self::WEBHOOK_SECRET,
            'environment' => 'sandbox',
            'events' => ['*'],
            'is_active' => true,
        ]);

        $event = WebhookEvent::create([
            'company_id' => $company->id,
            'event_type' => 'payment.succeeded',
            'payload' => ['payment_id' => $payment->id],
            'status' => WebhookStatus::PENDING->value,
        ]);

        $delivery = MerchantWebhookDelivery::create([
            'company_id' => $company->id,
            'payment_id' => $payment->id,
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
            'event' => 'payment.succeeded',
            'payload' => [
                'id' => 'evt_test_1',
                'event' => 'payment.succeeded',
                'environment' => 'sandbox',
                'data' => ['payment_id' => $payment->id, 'amount' => 10_000],
            ],
            'status' => WebhookStatus::PENDING->value,
            'attempts' => 0,
        ]);

        $captured = [];
        Http::fake(function (ClientRequest $request) use (&$captured) {
            $captured = [
                'url' => $request->url(),
                'body' => $request->body(),
                'signature' => $request->header('X-PayHub-Signature')[0] ?? null,
                'event' => $request->header('X-PayHub-Event')[0] ?? null,
                'delivery' => $request->header('X-PayHub-Delivery')[0] ?? null,
                'user_agent' => $request->header('User-Agent')[0] ?? null,
            ];

            return Http::response('{"received":true}', 200);
        });

        (new DeliverMerchantWebhook((int) $delivery->id))->handle();

        $this->assertSame('https://merchant.example.test/hooks/payhub', $captured['url']);
        $this->assertSame('payment.succeeded', $captured['event']);
        $this->assertSame($delivery->uuid, $captured['delivery']);
        $this->assertSame('PayHub-Webhooks/1.0', $captured['user_agent']);

        // Signature t=…,v1=… vérifiable avec le secret de l'endpoint (format Stripe).
        $this->assertNotNull($captured['signature']);
        $this->assertMatchesRegularExpression('/^t=\d+,v1=[0-9a-f]{64}$/', (string) $captured['signature']);
        $this->assertTrue(TimestampedHmacSignature::verify($captured['body'], self::WEBHOOK_SECRET, $captured['signature']));
        $this->assertFalse(TimestampedHmacSignature::verify($captured['body'].' ', self::WEBHOOK_SECRET, $captured['signature']));

        $delivery->refresh();
        $this->assertSame(WebhookStatus::DELIVERED, $delivery->status);
        $this->assertSame(200, $delivery->response_code);
        $this->assertSame(1, $delivery->attempts);
        $this->assertNotNull($delivery->delivered_at);
        $this->assertNull($delivery->next_retry_at);
        $this->assertSame('{"received":true}', $delivery->response_body);

        // L'événement parent est soldé une fois toutes ses livraisons livrées.
        $event->refresh();
        $this->assertSame(WebhookStatus::DELIVERED, $event->status);
        $this->assertNotNull($event->processed_at);

        // Un second handle() ne rejoue pas (CAS : plus en attente) et n'incrémente pas attempts.
        Http::fake(fn () => Http::response('should-not-be-called', 500));
        (new DeliverMerchantWebhook((int) $delivery->id))->handle();
        $this->assertSame(1, $delivery->refresh()->attempts);
        $this->assertSame(WebhookStatus::DELIVERED, $delivery->status);
    }

    public function test_deliver_merchant_webhook_schedules_retry_with_backoff_and_redacts_secrets(): void
    {
        [$company, $provider] = $this->merchantWithFakeProvider();
        $payment = $this->paymentFor($company, $provider);
        $endpoint = MerchantWebhookEndpoint::create([
            'company_id' => $company->id,
            'url' => 'https://merchant.example.test/hooks/retry',
            'secret' => self::WEBHOOK_SECRET,
            'environment' => 'sandbox',
            'events' => ['payment.*'],
            'is_active' => true,
        ]);

        $delivery = MerchantWebhookDelivery::create([
            'company_id' => $company->id,
            'payment_id' => $payment->id,
            'endpoint_id' => $endpoint->id,
            'event' => 'payment.failed',
            'payload' => ['id' => 'evt_test_2', 'event' => 'payment.failed', 'data' => []],
            'status' => WebhookStatus::PENDING->value,
            'attempts' => 0,
        ]);

        // Secrets factices assemblés à l'exécution (aucune chaîne de type secret commitée).
        $leakedSecret = 'sk'.'_live_'.'abcdef123456';
        $leakedBearer = 'eyJhbGciOiJIUzI1NiJ9'.'.payload.signature';

        Http::fake(fn () => Http::response(
            'Unauthorized: '.$leakedSecret.' rejected, Authorization: Bearer '.$leakedBearer,
            500,
        ));

        (new DeliverMerchantWebhook((int) $delivery->id))->handle();

        $delivery->refresh();
        $this->assertSame(WebhookStatus::PENDING, $delivery->status, 'Échec non définitif ⇒ repasse en attente de rejeu.');
        $this->assertSame(1, $delivery->attempts);
        $this->assertSame(500, $delivery->response_code);
        $this->assertNotNull($delivery->next_retry_at);
        // Premier échec ⇒ backoff de 60 s.
        $this->assertEqualsWithDelta(60, now()->diffInSeconds($delivery->next_retry_at), 2);

        // Redaction persistée du corps et du message d'erreur (aucun secret en base).
        $this->assertStringNotContainsString($leakedSecret, (string) $delivery->response_body);
        $this->assertStringContainsString('***REDACTED***', (string) $delivery->response_body);
        $this->assertStringNotContainsString('eyJhbGciOiJIUzI1NiJ9', (string) $delivery->response_body);
        $this->assertStringNotContainsString('abcdef123456', (string) $delivery->error_message);

        // Backoff suivant : attempts=2 ⇒ 300 s ; tentatives épuisées ⇒ `failed` définitif.
        $this->assertSame(300, MerchantWebhookDelivery::retryDelayForAttempt(2));

        $delivery->update(['attempts' => MerchantWebhookDelivery::maxAttempts() - 1]);
        (new DeliverMerchantWebhook((int) $delivery->id))->handle();

        $delivery->refresh();
        $this->assertSame(WebhookStatus::FAILED, $delivery->status);
        $this->assertSame(MerchantWebhookDelivery::maxAttempts(), $delivery->attempts);
        $this->assertNull($delivery->next_retry_at);
        $this->assertNotNull($delivery->error_message);
    }

    public function test_deliver_merchant_webhook_handles_connection_errors_and_inactive_endpoints(): void
    {
        [$company, $provider] = $this->merchantWithFakeProvider();
        $payment = $this->paymentFor($company, $provider);

        $endpoint = MerchantWebhookEndpoint::create([
            'company_id' => $company->id,
            'url' => 'https://merchant.example.test/hooks/dead',
            'secret' => self::WEBHOOK_SECRET,
            'environment' => 'sandbox',
            'events' => ['*'],
            'is_active' => true,
        ]);

        $delivery = MerchantWebhookDelivery::create([
            'company_id' => $company->id,
            'payment_id' => $payment->id,
            'endpoint_id' => $endpoint->id,
            'event' => 'payment.expired',
            'payload' => ['id' => 'evt_test_3', 'event' => 'payment.expired', 'data' => []],
            'status' => WebhookStatus::PENDING->value,
            'attempts' => 0,
        ]);

        Http::fake(fn () => throw new ConnectionException('cURL error 28: timed out'));

        (new DeliverMerchantWebhook((int) $delivery->id))->handle();

        $delivery->refresh();
        $this->assertSame(WebhookStatus::PENDING, $delivery->status);
        $this->assertSame(1, $delivery->attempts);
        $this->assertStringContainsString('Connexion au endpoint marchand impossible', (string) $delivery->error_message);

        // Endpoint désactivé entre-temps ⇒ échec définitif immédiat, sans appel réseau.
        $endpoint->update(['is_active' => false]);
        $second = MerchantWebhookDelivery::create([
            'company_id' => $company->id,
            'payment_id' => $payment->id,
            'endpoint_id' => $endpoint->id,
            'event' => 'payment.expired',
            'payload' => ['id' => 'evt_test_4', 'event' => 'payment.expired', 'data' => []],
            'status' => WebhookStatus::PENDING->value,
            'attempts' => 0,
        ]);

        Http::preventStrayRequests();
        (new DeliverMerchantWebhook((int) $second->id))->handle();

        $second->refresh();
        $this->assertSame(WebhookStatus::FAILED, $second->status);
        $this->assertStringContainsString('Endpoint webhook inactif', (string) $second->error_message);
    }

    // ─────────────────────────────────────────────────────────────────────
    // payhub:retry-webhooks
    // ─────────────────────────────────────────────────────────────────────

    public function test_retry_webhooks_reschedules_mature_deliveries_incoming_payloads_and_emails(): void
    {
        Queue::fake();

        [$company, $provider] = $this->merchantWithFakeProvider();
        $payment = $this->paymentFor($company, $provider);
        $endpoint = MerchantWebhookEndpoint::create([
            'company_id' => $company->id,
            'url' => 'https://merchant.example.test/hooks/retry-scheduler',
            'secret' => self::WEBHOOK_SECRET,
            'environment' => 'sandbox',
            'events' => ['*'],
            'is_active' => true,
        ]);

        $base = [
            'company_id' => $company->id,
            'payment_id' => $payment->id,
            'endpoint_id' => $endpoint->id,
            'event' => 'payment.succeeded',
            'payload' => ['id' => 'evt_test', 'data' => []],
            'attempts' => 1,
        ];

        $mature = MerchantWebhookDelivery::create(array_merge($base, [
            'status' => WebhookStatus::PENDING->value,
            'next_retry_at' => now()->subSeconds(5),
        ]));
        $notYetDue = MerchantWebhookDelivery::create(array_merge($base, [
            'status' => WebhookStatus::PENDING->value,
            'next_retry_at' => now()->addMinutes(10),
        ]));
        $exhausted = MerchantWebhookDelivery::create(array_merge($base, [
            'status' => WebhookStatus::FAILED->value,
            'attempts' => MerchantWebhookDelivery::maxAttempts(),
            'next_retry_at' => now()->subMinute(),
        ]));
        $neverScheduled = MerchantWebhookDelivery::create(array_merge($base, [
            'status' => WebhookStatus::RETRY->value,
            'next_retry_at' => null,
        ]));

        // Webhooks PSP entrants bloqués.
        $staleReceived = ProviderWebhook::create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'payment_id' => $payment->id,
            'external_event_id' => 'evt_stale_received',
            'event' => 'payment.succeeded',
            'payload' => ['id' => 'evt_stale_received'],
            'status' => 'received',
            'received_at' => now()->subMinutes(5),
        ]);
        $stuckProcessing = ProviderWebhook::create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'payment_id' => $payment->id,
            'external_event_id' => 'evt_stuck_processing',
            'event' => 'payment.succeeded',
            'payload' => ['id' => 'evt_stuck_processing'],
            'status' => 'processing',
            'received_at' => now()->subMinutes(30),
        ]);
        DB::table('provider_webhooks')
            ->where('id', $stuckProcessing->id)
            ->update(['updated_at' => now()->subMinutes(15)]);

        $freshReceived = ProviderWebhook::create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'payment_id' => $payment->id,
            'external_event_id' => 'evt_fresh_received',
            'event' => 'payment.succeeded',
            'payload' => ['id' => 'evt_fresh_received'],
            'status' => 'received',
            'received_at' => now()->subSeconds(10),
        ]);

        // Notifications email : seule la ligne mûre et non épuisée doit repartir.
        $matureEmail = Notification::create([
            'company_id' => $company->id,
            'type' => 'payment.succeeded',
            'channel' => 'email',
            'recipient' => 'client@example.test',
            'subject' => 'Paiement réussi',
            'message' => 'Merci',
            'status' => 'retry',
            'attempts' => 1,
            'max_attempts' => 3,
            'next_retry_at' => now()->subMinute(),
        ]);
        Notification::create([
            'company_id' => $company->id,
            'type' => 'payment.succeeded',
            'channel' => 'email',
            'recipient' => 'future@example.test',
            'subject' => 'Paiement réussi',
            'message' => 'Merci',
            'status' => 'pending',
            'attempts' => 1,
            'max_attempts' => 3,
            'next_retry_at' => now()->addHour(),
        ]);
        Notification::create([
            'company_id' => $company->id,
            'type' => 'payment.succeeded',
            'channel' => 'email',
            'recipient' => 'exhausted@example.test',
            'subject' => 'Paiement réussi',
            'message' => 'Merci',
            'status' => 'failed',
            'attempts' => 3,
            'max_attempts' => 3,
            'next_retry_at' => now()->subHour(),
        ]);

        $this->artisan('payhub:retry-webhooks')
            ->expectsOutputToContain('Reprise planifiée')
            ->assertSuccessful();

        Queue::assertPushed(DeliverMerchantWebhook::class, 1);
        Queue::assertPushed(DeliverMerchantWebhook::class, fn (DeliverMerchantWebhook $job): bool => $job->deliveryId === $mature->id);
        Queue::assertNotPushed(DeliverMerchantWebhook::class, fn (DeliverMerchantWebhook $job): bool => in_array($job->deliveryId, [
            $notYetDue->id, $exhausted->id, $neverScheduled->id,
        ], true));

        Queue::assertPushed(ProcessProviderWebhook::class, 2);
        Queue::assertPushed(ProcessProviderWebhook::class, fn (ProcessProviderWebhook $job): bool => in_array($staleReceived->id, [$job->webhookId], true));
        Queue::assertPushed(ProcessProviderWebhook::class, fn (ProcessProviderWebhook $job): bool => in_array($stuckProcessing->id, [$job->webhookId], true));
        Queue::assertNotPushed(ProcessProviderWebhook::class, fn (ProcessProviderWebhook $job): bool => $job->webhookId === $freshReceived->id);

        Queue::assertPushed(SendEmailNotification::class, 1);
        Queue::assertPushed(SendEmailNotification::class, fn (SendEmailNotification $job): bool => $job->notificationId === $matureEmail->id);

        // Compteur d'essais des webhooks PSP remis à `received` et prêt pour le worker.
        $this->assertSame('received', $staleReceived->refresh()->status);
        $this->assertSame('received', $stuckProcessing->refresh()->status);
        $this->assertSame('received', $freshReceived->refresh()->status);
        $this->assertSame(NotificationStatus::PENDING, $matureEmail->refresh()->status);

        // Les livraisons non mûres restent inchangées.
        $this->assertSame(WebhookStatus::PENDING, $notYetDue->refresh()->status);
        $this->assertSame(WebhookStatus::FAILED, $exhausted->refresh()->status);
    }

    // ─────────────────────────────────────────────────────────────────────
    // payhub:expire-payments
    // ─────────────────────────────────────────────────────────────────────

    public function test_expire_payments_respects_grace_and_never_expires_processing_payments(): void
    {
        [$company, $provider] = $this->merchantWithFakeProvider();

        $overdue = $this->paymentFor($company, $provider, [
            'status' => PaymentStatus::PENDING->value,
            'expires_at' => now()->subMinutes(30),
        ]);
        $withinGrace = $this->paymentFor($company, $provider, [
            'status' => PaymentStatus::PENDING->value,
            'expires_at' => now()->subMinutes(2),
        ]);
        $processing = $this->paymentFor($company, $provider, [
            'status' => PaymentStatus::PROCESSING->value,
            'expires_at' => now()->subHours(3),
            'provider_transaction_id' => 'fake_txn_processing',
        ]);
        $alreadyPaid = $this->paymentFor($company, $provider, [
            'status' => PaymentStatus::SUCCESS->value,
            'expires_at' => now()->subHours(3),
        ]);

        $checkoutExpired = CheckoutSession::create([
            'company_id' => $company->id,
            'payment_id' => $overdue->id,
            'token' => 'cs_test_expired_token',
            'amount' => 10_000,
            'currency' => 'BIF',
            'status' => 'pending',
            'expires_at' => now()->subMinutes(10),
        ]);
        $checkoutFuture = CheckoutSession::create([
            'company_id' => $company->id,
            'payment_id' => null,
            'token' => 'cs_test_future_token',
            'amount' => 10_000,
            'currency' => 'BIF',
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        $intentExpired = PaymentIntent::create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'amount' => 10_000,
            'currency' => 'BIF',
            'status' => 'pending',
            'expires_at' => now()->subMinutes(10),
        ]);
        $intentFuture = PaymentIntent::create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'amount' => 10_000,
            'currency' => 'BIF',
            'status' => 'pending',
            'expires_at' => now()->addHour(),
        ]);

        // --grace=5 : tout ce qui a expiré il y a moins de 5 minutes est préservé.
        $this->artisan('payhub:expire-payments', ['--grace' => 5])
            ->expectsOutputToContain('Expiration terminée : 1 paiement(s), 1 session(s) checkout, 1 intention(s).')
            ->assertSuccessful();

        $this->assertSame(PaymentStatus::EXPIRED, $overdue->refresh()->status);
        $this->assertSame(PaymentStatus::PENDING, $withinGrace->refresh()->status);
        $this->assertSame(PaymentStatus::PROCESSING, $processing->refresh()->status, 'Un paiement processing n\'est jamais expiré aveuglément.');
        $this->assertSame(PaymentStatus::SUCCESS, $alreadyPaid->refresh()->status);

        $this->assertSame('expired', (string) $checkoutExpired->refresh()->status->value);
        $this->assertSame('pending', (string) $checkoutFuture->refresh()->status->value);
        $this->assertSame('cancelled', (string) $intentExpired->refresh()->status->value);
        $this->assertSame('pending', (string) $intentFuture->refresh()->status->value);

        // Les sessions checkout sans paiement lié n'expirent que la session.
        $this->assertSame(PaymentStatus::PENDING, $withinGrace->refresh()->status);
    }

    // ─────────────────────────────────────────────────────────────────────
    // payhub:reconcile-payments
    // ─────────────────────────────────────────────────────────────────────

    public function test_reconcile_payments_settles_stale_processing_payments_outside_sql_transaction(): void
    {
        [$company, $provider, $config] = $this->merchantWithFakeProvider();

        $staleProcessing = $this->paymentFor($company, $provider, [
            'status' => PaymentStatus::PROCESSING->value,
            'provider_transaction_id' => 'fake_txn_stale',
            'metadata' => ['fake_simulation' => ['outcome' => 'succeeded']],
        ]);
        $staleFailed = $this->paymentFor($company, $provider, [
            'status' => PaymentStatus::PROCESSING->value,
            'provider_transaction_id' => 'fake_txn_failed',
            'metadata' => ['fake_simulation' => ['outcome' => 'failed']],
        ]);
        $stillPending = $this->paymentFor($company, $provider, [
            'status' => PaymentStatus::PENDING->value,
            'provider_transaction_id' => 'fake_txn_pending',
            'metadata' => ['fake_simulation' => ['outcome' => 'pending']],
        ]);
        $recent = $this->paymentFor($company, $provider, [
            'status' => PaymentStatus::PROCESSING->value,
            'provider_transaction_id' => 'fake_txn_recent',
            'metadata' => ['fake_simulation' => ['outcome' => 'succeeded']],
        ]);

        $transactionLevel = DB::transactionLevel();
        $old = now()->subMinutes(45);
        DB::table('payments')->whereIn('id', [$staleProcessing->id, $staleFailed->id, $stillPending->id])
            ->update(['updated_at' => $old]);

        $this->artisan('payhub:reconcile-payments', ['--older-than' => 15, '--health' => true])
            ->expectsOutputToContain('Réconciliation terminée : 2 soldé(s)/mis à jour')
            ->assertSuccessful();

        $this->assertSame(PaymentStatus::SUCCESS, $staleProcessing->refresh()->status);
        $this->assertNotNull($staleProcessing->paid_at);
        $this->assertSame(PaymentStatus::FAILED, $staleFailed->refresh()->status);
        $this->assertSame(PaymentStatus::PENDING, $stillPending->refresh()->status);
        $this->assertSame(PaymentStatus::PROCESSING, $recent->refresh()->status, 'Trop récent pour être réconcilié.');

        // Le PSP a bien été sollicité hors transaction SQL et sa santé rafraîchie.
        $this->assertTrue(ProviderLog::withoutTenancy()->where('operation', 'fetch_status')->exists());
        $this->assertNotNull($config->refresh()->last_health_check);

        // La commande ne laisse aucune transaction ouverte (PSP appelé hors transaction).
        $this->assertSame($transactionLevel, DB::transactionLevel());
    }

    public function test_expire_and_reconcile_commands_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->map(fn ($event): string => (string) $event->command)
            ->implode("\n");

        foreach (['payhub:expire-payments', 'payhub:reconcile-payments', 'payhub:retry-webhooks', 'payhub:cleanup-logs'] as $command) {
            $this->assertStringContainsString($command, $events, "La commande {$command} doit être planifiée.");
        }
    }

    public function test_fake_gateway_can_be_constructed_for_reconciliation(): void
    {
        // Garde-fou : le driver utilisé par la réconciliation hors-ligne reste le simulateur.
        $this->assertSame('fake', (new FakeGateway)->slug());
    }
}
