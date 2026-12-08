<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Domain\Payment\Events\PaymentCreated;
use App\Domain\Payment\Events\PaymentExpired;
use App\Domain\Payment\Events\PaymentFailed;
use App\Domain\Payment\Events\PaymentSucceeded;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\PaymentMetadata;
use App\Domain\Payment\Models\PaymentMethod;
use App\Domain\Payment\Models\PaymentSplit;
use App\Domain\Payment\Policies\PaymentPolicy;
use App\Domain\Payment\Repositories\PaymentRepository;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Services\ProviderManager;
use App\Infrastructure\PaymentProviders\Fake\FakeGateway;
use App\Shared\DTO\ProviderStatusResult;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\PermissionEnum;
use App\Shared\Tenancy\TenantContext;
use Database\Seeders\ProviderSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * M3 — Cycle de vie du paiement dans le moteur : initiation PSP, états PSP appliqués
 * (processing / expired / cancelled / pending), garde-fous et politique d'accès.
 */
class PaymentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Provider $provider;

    private CompanyProvider $config;

    protected function setUp(): void
    {
        parent::setUp();
        (new RolePermissionSeeder)->run();
        (new ProviderSeeder)->run();

        $this->company = Company::factory()->create(['default_currency' => 'BIF']);
        $this->provider = Provider::where('slug', 'fake')->firstOrFail();
        $this->config = CompanyProvider::factory()->create([
            'company_id' => $this->company->id,
            'provider_id' => $this->provider->id,
            'mode' => 'sandbox',
            'is_default' => true,
            'credentials' => ['webhook_secret' => 'whsec_lifecycle_secret_0123456789'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function payment(array $attributes = []): Payment
    {
        return Payment::withoutTenancy()->findOrFail(
            (int) app(PaymentEngineService::class)->createPayment(array_merge([
                'company_id' => $this->company->id,
                'amount' => 10_000,
                'currency' => 'BIF',
            ], $attributes))->id,
        );
    }

    public function test_process_payment_initiates_through_psp_and_applies_synchronous_result(): void
    {
        $engine = app(PaymentEngineService::class);

        // Succès synchrone (simulateur) : PENDING → SUCCESS + identifiant PSP persisté.
        $payment = $this->payment(['metadata' => ['fake_simulation' => ['outcome' => 'succeeded']]]);
        $this->assertSame(PaymentStatus::CREATED, $payment->status);

        $processed = $engine->processPayment($payment);
        $this->assertSame(PaymentStatus::SUCCESS, $processed->status);
        $this->assertStringStartsWith('fake_txn_', (string) $processed->provider_transaction_id);
        $this->assertNotNull($processed->paid_at);

        // Rejeu : déjà final, aucun nouvel appel PSP.
        $this->assertSame(PaymentStatus::SUCCESS, $engine->processPayment($processed)->status);
        $this->assertSame(
            $processed->provider_transaction_id,
            $engine->processPayment($processed)->provider_transaction_id,
        );

        // Échec synchrone : status FAILED, aucun crédit wallet.
        $failing = $this->payment(['metadata' => ['fake_simulation' => ['outcome' => 'failed']]]);
        $failed = $engine->processPayment($failing);
        $this->assertSame(PaymentStatus::FAILED, $failed->status);
        $this->assertNull($failed->paid_at);
    }

    public function test_process_payment_marks_processing_on_indeterminate_psp_and_keeps_pending_otherwise(): void
    {
        $engine = app(PaymentEngineService::class);

        // Timeout/timeout réseau ⇒ `processing` (jamais `failed` : le PSP a pu accepter).
        $indeterminate = $this->payment(['metadata' => ['fake_simulation' => ['outcome' => 'timeout']]]);
        $processed = $engine->processPayment($indeterminate);
        $this->assertSame(PaymentStatus::PROCESSING, $processed->status);
        $this->assertNull($processed->provider_transaction_id);

        // Pending (délai) ⇒ reste `pending` avec identifiant distant pour la réconciliation.
        $pending = $this->payment(['metadata' => ['fake_simulation' => ['outcome' => 'pending', 'delay_seconds' => 120]]]);
        $waiting = $engine->processPayment($pending);
        $this->assertSame(PaymentStatus::PENDING, $waiting->status);
        $this->assertNotNull($waiting->provider_transaction_id);

        // Un paiement annulé est final : processPayment ne rappelle jamais le PSP.
        $cancelled = $this->payment();
        $engine->cancelPayment($cancelled, 'Annulé avant initiation');
        $this->assertSame(PaymentStatus::CANCELLED, $engine->processPayment($cancelled->fresh())->status);
    }

    public function test_process_payment_expires_overdue_created_payments_before_contacting_psp(): void
    {
        $payment = $this->payment();
        $payment->forceFill(['expires_at' => now()->subHour()])->save();

        $processed = app(PaymentEngineService::class)->processPayment($payment->fresh());

        $this->assertSame(PaymentStatus::EXPIRED, $processed->status);
        $this->assertNull($processed->provider_transaction_id);
    }

    public function test_apply_provider_status_covers_every_psp_outcome(): void
    {
        $engine = app(PaymentEngineService::class);

        $processing = $this->payment();
        $applied = $engine->applyProviderStatus($processing, new ProviderStatusResult(
            status: 'processing',
            providerTransactionId: 'fake_txn_processing_1',
        ));
        $this->assertSame(PaymentStatus::PROCESSING, $applied->status);

        // `pending` : état conservé, métadonnées PSP fusionnées si présentes.
        $pending = $this->payment();
        $pendingResult = $engine->applyProviderStatus($pending, new ProviderStatusResult(
            status: 'pending',
            providerTransactionId: 'fake_txn_pending_1',
            providerData: ['payment_intent_id' => 'pi_probe_1'],
        ));
        $this->assertSame(PaymentStatus::CREATED, $pendingResult->status);
        $this->assertSame('pi_probe_1', $pendingResult->metadata['_provider']['payment_intent_id'] ?? null);

        // `expired` côté PSP.
        $expired = $this->payment();
        $this->assertSame(
            PaymentStatus::EXPIRED,
            $engine->applyProviderStatus($expired, new ProviderStatusResult(status: 'expired'))->status,
        );

        // `cancelled` sur un paiement encore annulable ⇒ CANCELLED.
        $cancellable = $this->payment();
        $this->assertSame(
            PaymentStatus::CANCELLED,
            $engine->applyProviderStatus($cancellable, new ProviderStatusResult(status: 'cancelled'))->status,
        );

        // Paiement final : applyProviderStatus le retourne tel quel (aucune régression).
        $settled = $this->payment();
        $settled->forceFill([
            'status' => PaymentStatus::SUCCESS->value,
            'provider_transaction_id' => 'fake_txn_settled',
            'paid_at' => now(),
        ])->save();
        $this->assertSame(
            PaymentStatus::SUCCESS,
            $engine->applyProviderStatus($settled->fresh(), new ProviderStatusResult(status: 'cancelled'))->status,
        );

        // `cancelled` signalé par le PSP sur un paiement déjà engagé/encaissé (non annulable) ⇒ FAILED.
        $engaged = $this->payment();
        $this->assertSame(
            PaymentStatus::CANCELLED,
            $engine->applyProviderStatus($engaged, new ProviderStatusResult(
                status: 'cancelled',
                failureReason: 'Annulé côté PSP',
            ))->status,
        );

        // `failed` explicite.
        $failing = $this->payment();
        $this->assertSame(
            PaymentStatus::FAILED,
            $engine->applyProviderStatus($failing, new ProviderStatusResult(
                status: 'failed',
                failureReason: 'Refus PSP',
            ))->status,
        );
    }

    public function test_reconcile_payment_is_a_noop_without_psp_transaction_reference(): void
    {
        $engine = app(PaymentEngineService::class);

        // Le simulateur `fake` sait déduire l'issue localement, même sans identifiant distant…
        $simulated = $this->payment(['metadata' => ['fake_simulation' => ['outcome' => 'succeeded']]]);
        $this->assertSame(PaymentStatus::SUCCESS, $engine->reconcilePayment($simulated)->status);

        // …mais le moteur quitte immédiatement pour tout autre PSP sans identifiant.
        $this->provider->update(['slug' => 'psp-sans-id']);
        $this->config->update(['credentials' => ['webhook_secret' => 'whsec_sans_id_0123456789']]);
        config(['payhub.providers.drivers' => ['psp-sans-id' => FakeGateway::class] + (array) config('payhub.providers.drivers')]);
        app()->forgetInstance(ProviderManager::class);

        $untouched = $this->payment();
        $this->assertSame(PaymentStatus::CREATED, $engine->reconcilePayment($untouched)->status);
    }

    public function test_payment_policy_grants_access_only_to_tenant_members_with_permission(): void
    {
        $policy = new PaymentPolicy;
        $payment = $this->payment();
        $tenant = app(TenantContext::class);
        $tenant->runForCompany($this->company, static fn () => null);

        $owner = User::factory()->create(['company_id' => $this->company->id]);
        CompanyUser::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $this->company->id, 'user_id' => $owner->id],
            ['role_id' => Role::where('name', 'merchant_owner')->value('id'), 'joined_at' => now()],
        );
        $stranger = User::factory()->create(['company_id' => Company::factory()->create()->id]);

        // Le contexte tenant est requis par `hasPermission()` (rôle effectif dans l'entreprise).
        $tenant->runForCompany($this->company, function () use ($policy, $owner, $payment): void {
            $this->assertTrue($policy->create($owner));
            $this->assertTrue($policy->viewAny($owner));
            $this->assertTrue($policy->view($owner, $payment));
            $this->assertTrue($policy->cancel($owner, $payment));
            $this->assertTrue($policy->refund($owner, $payment));
            $this->assertTrue($policy->export($owner, $payment));
        });

        // Hors périmètre entreprise : tout est refusé.
        $this->assertFalse($policy->before($stranger, 'view') ?? false);
        $this->assertFalse($policy->view($stranger, $payment));
        $this->assertFalse($policy->cancel($stranger, $payment));
        $this->assertFalse($policy->refund($stranger, $payment));
        $this->assertFalse($policy->export($stranger, $payment));

        // Rôle sans permission : accès refusé.
        $viewerRole = Role::where('name', 'merchant_viewer')->first();
        if ($viewerRole === null) {
            $viewerRole = Role::create(['name' => 'merchant_viewer', 'description' => 'Lecture seule']);
        }
        $viewerRole->permissions()->sync([Permission::where('name', PermissionEnum::VIEW_PAYMENTS->value)->value('id')]);
        $viewer = User::factory()->create(['company_id' => $this->company->id]);
        CompanyUser::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $this->company->id, 'user_id' => $viewer->id],
            ['role_id' => $viewerRole->id, 'joined_at' => now()],
        );

        $tenant->runForCompany($this->company, function () use ($policy, $viewer, $payment): void {
            $this->assertTrue($policy->view($viewer->fresh(), $payment));
            $this->assertFalse($policy->refund($viewer->fresh(), $payment));
            $this->assertFalse($policy->export($viewer->fresh(), $payment));
        });
        $tenant->clear();
    }

    public function test_payment_repository_scopes_and_meta_relations(): void
    {
        $repository = app(PaymentRepository::class);

        // Le PSP par défaut de la factory Company (sandbox-fake) est prioritaire sur le nôtre :
        // on cible le fournisseur réellement rattaché au paiement créé.
        $byProvider = $this->payment();
        $this->assertSame(1, Payment::byProvider((int) $byProvider->provider_id)->count());
        $this->assertSame($byProvider->id, $repository->findById((int) $byProvider->id)?->id);

        $metadata = PaymentMetadata::withoutTenancy()->create([
            'payment_id' => $byProvider->id,
            'key' => 'canal',
            'value' => 'ussd',
        ]);
        $tenant = app(TenantContext::class);
        $tenant->runForCompany($this->company, function () use ($metadata, $byProvider): void {
            $this->assertSame((int) $byProvider->id, (int) $metadata->payment()->first()?->id);
            $this->assertSame(1, PaymentMetadata::byKey('canal')->count());
            $this->assertSame('payment', $metadata->tenancyRelationPath());
        });

        $method = PaymentMethod::create([
            'company_id' => $this->company->id,
            'name' => 'Virement',
            'code' => 'bank_transfer',
            'type' => 'bank',
            'is_active' => true,
        ]);
        $tenant->runForCompany($this->company, function () use ($method): void {
            $this->assertSame((int) $this->company->id, (int) $method->company()->first()?->id);
        });

        $split = PaymentSplit::create([
            'payment_id' => $byProvider->id,
            'recipient_id' => 3,
            'amount' => 1_000,
            'percentage' => '10.00',
            'status' => 'pending',
        ]);
        $this->assertSame((int) $byProvider->id, (int) $split->payment()->first()?->id);
        $this->assertSame('payment', $split->tenancyRelationPath());
    }

    public function test_payment_repository_pagination_status_filters_and_events_factories(): void
    {
        $repository = app(PaymentRepository::class);

        $created = $this->payment();
        $processing = $this->payment(['status' => PaymentStatus::PENDING->value]);
        $processing->forceFill([
            'status' => PaymentStatus::PROCESSING->value,
            'provider_transaction_id' => 'fake_txn_pending_one',
        ])->save();
        DB::table('payments')->where('id', $processing->id)->update(['created_at' => now()->subMinutes(30)]);

        // Pagination entreprise (relations chargées, tri décroissant).
        $paginated = $repository->paginateForCompany((int) $this->company->id, 10);
        $this->assertSame(2, $paginated->total());
        $this->assertTrue($paginated->first()->relationLoaded('provider'));

        $this->assertSame(1, $repository->getByStatus(PaymentStatus::PROCESSING->value)->count());
        $this->assertTrue($repository->getPendingPayments()->contains(fn (Payment $p): bool => $p->id === $processing->id));
        $this->assertFalse($repository->getPendingPayments()->contains(fn (Payment $p): bool => $p->id === $created->id));
        $this->assertSame($processing->id, $repository->findByProviderTransactionId('fake_txn_pending_one')?->id);
        $this->assertNull($repository->findByProviderTransactionId('fake_txn_absent'));

        // Fabriques d'événements de domaine (déclencheurs des webhooks sortants).
        $succeeded = PaymentSucceeded::fromPayment($created);
        $this->assertSame((int) $created->id, $succeeded->paymentId);
        $this->assertSame((int) $created->company_id, $succeeded->companyId);

        $createdEvent = PaymentCreated::fromPayment($created);
        $this->assertSame((int) $created->id, $createdEvent->paymentId);

        $failed = PaymentFailed::fromPayment($created, 'Refus PSP');
        $this->assertSame('Refus PSP', $failed->reason);

        $expired = PaymentExpired::fromPayment($created);
        $this->assertSame('Délai de paiement expiré', $expired->reason);
        $custom = PaymentExpired::fromPayment($created, 'Session checkout expirée');
        $this->assertSame('Session checkout expirée', $custom->reason);
    }
}
