<?php

namespace Tests\Feature;

use App\Domain\Customer\Models\Customer;
use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Repositories\PaymentRepository;
use App\Domain\Refund\Models\Refund;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\RefundStatus;
use App\Shared\Enums\WalletStatus;
use App\Shared\Tenancy\TenantContext;
use Database\Factories\ApiKeyFactory;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiTenancyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $ownerA;

    private User $ownerB;

    private ApiKey $keyA;

    private ApiKey $keyB;

    private string $tokenA;

    private string $tokenB;

    protected function setUp(): void
    {
        parent::setUp();

        (new RolePermissionSeeder)->run();
        $ownerRole = Role::where('name', 'merchant_owner')->firstOrFail();

        $this->companyA = Company::factory()->create(['name' => 'Entreprise A']);
        $this->companyB = Company::factory()->create(['name' => 'Entreprise B']);

        $this->ownerA = $this->makeOwner($this->companyA, $ownerRole, 'owner.a@example.com');
        $this->ownerB = $this->makeOwner($this->companyB, $ownerRole, 'owner.b@example.com');

        $this->tokenA = $this->ownerA->createToken('test-a')->plainTextToken;
        $this->tokenB = $this->ownerB->createToken('test-b')->plainTextToken;

        $this->keyA = ApiKey::factory()->create(['company_id' => $this->companyA->id]);
        $this->keyB = ApiKey::factory()->create(['company_id' => $this->companyB->id]);

        Wallet::factory()->create(['company_id' => $this->companyA->id, 'currency' => 'EUR']);
        Wallet::factory()->create(['company_id' => $this->companyB->id, 'currency' => 'EUR']);
    }

    private function makeOwner(Company $company, Role $role, string $email): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'company_id' => $company->id,
            'role_id' => null,
        ]);

        CompanyUser::where('company_id', $company->id)->where('user_id', $user->id)->delete();
        CompanyUser::create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role_id' => $role->id,
            'joined_at' => now(),
        ]);

        return $user;
    }

    private function asUserA(array $extraHeaders = []): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(array_merge([
            'Authorization' => 'Bearer '.$this->tokenA,
        ], $extraHeaders));
    }

    private function asKeyA(array $extraHeaders = []): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(array_merge([
            'X-PUBLIC-KEY' => $this->keyA->public_key,
            'X-SECRET-KEY' => ApiKeyFactory::TEST_SECRET,
        ], $extraHeaders));
    }

    private function assertForbiddenOrNotFound($response): void
    {
        $this->assertContains(
            $response->status(),
            [403, 404],
            "Statut inattendu {$response->status()} : ".$response->getContent()
        );
        $this->assertFalse((bool) $response->json('success'));
    }

    // ==================== PAYMENTS ====================

    public function test_payments_are_isolated_between_companies_for_sanctum_and_api_keys(): void
    {
        $paymentA = Payment::factory()->create(['company_id' => $this->companyA->id, 'status' => PaymentStatus::PENDING->value]);
        $paymentB = Payment::factory()->create(['company_id' => $this->companyB->id, 'status' => PaymentStatus::PENDING->value]);

        foreach (['user' => $this->asUserA(), 'key' => $this->asKeyA()] as $client) {
            // Liste : uniquement les paiements de A, même si company_id=B est demandé en query.
            $list = $client->getJson('/api/v1/payments')->assertOk();
            $this->assertSame([$paymentA->id], array_column($list->json('data'), 'id'));

            $filtered = $client->getJson('/api/v1/payments?company_id='.$this->companyB->id);
            $this->assertForbiddenOrNotFound($filtered);

            // Lecture directe du paiement B : 404 via Global Scope.
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/payments/'.$paymentB->id));
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/payments/'.$paymentB->id.'/status'));

            // Écriture sur le paiement B : refusée et sans effet de bord.
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/payments/'.$paymentB->id.'/cancel', ['reason' => 'fraude']));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/payments/'.$paymentB->id.'/process'));

            // Création en déclarant company_id=B dans le body : refusée.
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/payments', [
                'company_id' => $this->companyB->id,
                'amount' => 5000,
                'currency' => 'EUR',
            ]));

            // Stats : ne reflètent que A.
            $stats = $client->getJson('/api/v1/payments/stats')->assertOk();
            $this->assertSame(1, (int) $stats->json('data.total_payments'));
        }

        $this->assertSame(PaymentStatus::PENDING, $paymentB->fresh()->status);
        $this->assertSame(1, Payment::withoutTenancy()->where('company_id', $this->companyB->id)->count());

        // Chemin nominal : A lit et annule SON paiement.
        $this->asUserA()->getJson('/api/v1/payments/'.$paymentA->id)->assertOk();
        $this->asKeyA()->postJson('/api/v1/payments/'.$paymentA->id.'/cancel', ['reason' => 'test'])->assertOk();
    }

    public function test_idempotency_key_is_scoped_per_company_without_cross_tenant_collision(): void
    {
        $first = $this->asUserA()->postJson('/api/v1/payments', [
            'amount' => 1200, 'currency' => 'EUR', 'idempotency_key' => 'order-123',
        ])->assertCreated();
        $firstId = $first->json('data.id');

        // Même entreprise + même clé + même charge utile : 200 + Idempotent-Replay (même ressource, zéro doublon).
        $this->asUserA()->postJson('/api/v1/payments', [
            'amount' => 1200, 'currency' => 'EUR', 'idempotency_key' => 'order-123',
        ])->assertOk()
            ->assertHeader('Idempotent-Replay', 'true')
            ->assertJsonPath('data.id', $firstId);

        // Même entreprise + même clé + charge utile DIFFÉRENTE : 409 Conflict.
        $this->asUserA()->postJson('/api/v1/payments', [
            'amount' => 1201, 'currency' => 'EUR', 'idempotency_key' => 'order-123',
        ])->assertStatus(409);

        // Autre entreprise + même clé métier : autorisée (idempotence par tenant).
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$this->tokenB])
            ->postJson('/api/v1/payments', [
                'amount' => 1200, 'currency' => 'EUR', 'idempotency_key' => 'order-123',
            ])
            ->assertCreated();

        $this->assertSame(2, Payment::withoutTenancy()->where('idempotency_key', 'order-123')->count());
        $repo = app(PaymentRepository::class);
        $this->assertSame($this->companyA->id, $repo->findByIdempotencyKey($this->companyA->id, 'order-123')?->company_id);
        $this->assertSame($this->companyB->id, $repo->findByIdempotencyKey($this->companyB->id, 'order-123')?->company_id);
    }

    // ==================== REFUNDS ====================

    public function test_refunds_are_isolated_via_parent_payment(): void
    {
        $paymentA = Payment::factory()->create(['company_id' => $this->companyA->id, 'status' => PaymentStatus::SUCCESS->value, 'amount' => 1000]);
        $paymentB = Payment::factory()->create(['company_id' => $this->companyB->id, 'status' => PaymentStatus::SUCCESS->value, 'amount' => 1000]);

        $refundB = Refund::create([
            'uuid' => (string) Str::uuid(),
            'payment_id' => $paymentB->id,
            'reference' => 'REF_B_001',
            'amount' => 500,
            'reason' => 'Remboursement B',
            'status' => RefundStatus::PENDING->value,
        ]);

        foreach (['user' => $this->asUserA(), 'key' => $this->asKeyA()] as $client) {
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/refunds/payment/'.$paymentB->id));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/refunds/payment/'.$paymentB->id, ['amount' => 100]));
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/refunds/payment/'.$paymentB->id.'/'.$refundB->id));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/refunds/payment/'.$paymentB->id.'/'.$refundB->id.'/process'));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/refunds/payment/'.$paymentB->id.'/'.$refundB->id.'/cancel'));

            // Routes indexées par entreprise B
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/refunds/company/'.$this->companyB->id));
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/refunds/company/'.$this->companyB->id.'/stats'));

            $own = $client->getJson('/api/v1/refunds/company/'.$this->companyA->id)->assertOk();
            $this->assertCount(0, $own->json('data'));
        }

        $this->assertSame(RefundStatus::PENDING, $refundB->fresh()->status);
        $this->assertSame(1, Refund::withoutTenancy()->count());
    }

    // ==================== WALLETS ====================

    public function test_wallets_are_isolated_in_read_and_freeze(): void
    {
        foreach (['user' => $this->asUserA(), 'key' => $this->asKeyA()] as $client) {
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/wallet/company/'.$this->companyB->id));
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/wallet/company/'.$this->companyB->id.'/EUR'));
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/wallet/company/'.$this->companyB->id.'/EUR/transactions'));
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/wallet/company/'.$this->companyB->id.'/stats'));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/wallet/company/'.$this->companyB->id, ['currency' => 'USD']));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/wallet/company/'.$this->companyB->id.'/EUR/freeze'));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/wallet/company/'.$this->companyB->id.'/EUR/unfreeze'));

            $balances = $client->getJson('/api/v1/wallet/company/'.$this->companyA->id)->assertOk();
            $this->assertCount(1, $balances->json('data'));
        }

        $walletB = Wallet::withoutTenancy()->where('company_id', $this->companyB->id)->where('currency', 'EUR')->firstOrFail();
        $this->assertSame(WalletStatus::ACTIVE, $walletB->status);
        $this->assertSame(1, Wallet::withoutTenancy()->where('company_id', $this->companyB->id)->count());
    }

    // ==================== CUSTOMERS ====================

    public function test_customers_are_isolated_in_read_and_write(): void
    {
        $customerA = Customer::factory()->create(['company_id' => $this->companyA->id]);
        $customerB = Customer::factory()->create(['company_id' => $this->companyB->id, 'first_name' => 'OriginalB']);

        foreach (['user' => $this->asUserA(), 'key' => $this->asKeyA()] as $client) {
            $list = $client->getJson('/api/v1/customers/company/'.$this->companyA->id)->assertOk();
            $this->assertSame([$customerA->id], array_column($list->json('data'), 'id'));

            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/customers/company/'.$this->companyB->id));
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/customers/company/'.$this->companyB->id.'/'.$customerB->id));
            $this->assertForbiddenOrNotFound($client->putJson('/api/v1/customers/company/'.$this->companyB->id.'/'.$customerB->id, ['first_name' => 'Pirate']));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/customers/company/'.$this->companyB->id.'/'.$customerB->id.'/block'));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/customers/company/'.$this->companyB->id, [
                'first_name' => 'Intrus', 'email' => 'intrus@example.com',
            ]));
            // Tenter d'adresser le customer B via l'URL de A : 404 grâce au double filtre company_id.
            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/customers/company/'.$this->companyA->id.'/'.$customerB->id));
        }

        $this->assertSame('OriginalB', $customerB->fresh()->first_name);
    }

    // ==================== API KEYS ====================

    public function test_api_keys_cannot_be_listed_rotated_or_revoked_across_tenants(): void
    {
        // Isolation inter-entreprises via Sanctum (propriétaire A vs ressources B).
        $client = $this->asUserA();
        $this->assertForbiddenOrNotFound($client->getJson('/api/v1/api-keys/company/'.$this->companyB->id));
        $this->assertForbiddenOrNotFound($client->postJson('/api/v1/api-keys', [
            'company_id' => $this->companyB->id,
            'name' => 'Clé pirate',
        ]));
        $this->assertForbiddenOrNotFound($client->postJson('/api/v1/api-keys/'.$this->keyB->id.'/rotate'));
        $this->assertForbiddenOrNotFound($client->deleteJson('/api/v1/api-keys/'.$this->keyB->id));

        $own = $client->getJson('/api/v1/api-keys/company/'.$this->companyA->id)->assertOk();
        $this->assertSame([$this->keyA->id], array_column($own->json('data'), 'id'));

        // Une clé API ne peut jamais gérer d'autres clés API, même dans sa propre entreprise.
        $this->asKeyA()->getJson('/api/v1/api-keys/company/'.$this->companyA->id)->assertForbidden();
        $this->asKeyA()->postJson('/api/v1/api-keys', ['company_id' => $this->companyA->id, 'name' => 'Escalade'])->assertForbidden();
        $this->assertForbiddenOrNotFound($this->asKeyA()->deleteJson('/api/v1/api-keys/'.$this->keyB->id));

        $this->assertSame('active', $this->keyB->fresh()->status);
        $this->assertSame(1, ApiKey::withoutTenancy()->where('company_id', $this->companyB->id)->count());
    }

    // ==================== WEBHOOK ENDPOINTS ====================

    public function test_merchant_webhook_endpoints_are_isolated(): void
    {
        $endpointA = MerchantWebhookEndpoint::create([
            'company_id' => $this->companyA->id,
            'url' => 'https://a.example.com/webhook',
            'secret' => str_repeat('a', 32),
            'events' => ['payment.succeeded'],
            'is_active' => true,
        ]);
        $endpointB = MerchantWebhookEndpoint::create([
            'company_id' => $this->companyB->id,
            'url' => 'https://b.example.com/webhook',
            'secret' => str_repeat('b', 32),
            'events' => ['payment.succeeded'],
            'is_active' => true,
        ]);

        foreach (['user' => $this->asUserA(), 'key' => $this->asKeyA()] as $client) {
            $own = $client->getJson('/api/v1/webhooks/endpoints/company/'.$this->companyA->id)->assertOk();
            $this->assertSame([$endpointA->id], array_column($own->json('data'), 'id'));

            $this->assertForbiddenOrNotFound($client->getJson('/api/v1/webhooks/endpoints/company/'.$this->companyB->id));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/webhooks/endpoints/company/'.$this->companyB->id, [
                'url' => 'https://attacker.example.com/hook',
            ]));
            $this->assertForbiddenOrNotFound($client->putJson('/api/v1/webhooks/endpoints/company/'.$this->companyB->id.'/'.$endpointB->id, [
                'url' => 'https://attacker.example.com/hook',
            ]));
            $this->assertForbiddenOrNotFound($client->deleteJson('/api/v1/webhooks/endpoints/company/'.$this->companyB->id.'/'.$endpointB->id));
            $this->assertForbiddenOrNotFound($client->postJson('/api/v1/webhooks/endpoints/company/'.$this->companyB->id.'/'.$endpointB->id.'/deactivate'));
        }

        $this->assertSame('https://b.example.com/webhook', $endpointB->fresh()->url);
        $this->assertTrue((bool) $endpointB->fresh()->is_active);
    }

    // ==================== COMPANIES, USERS & ADMIN ====================

    public function test_company_policy_denies_cross_tenant_view_update_suspend_delete(): void
    {
        $this->assertForbiddenOrNotFound($this->asUserA()->getJson('/api/v1/companies/'.$this->companyB->id));
        $this->assertForbiddenOrNotFound($this->asUserA()->putJson('/api/v1/companies/'.$this->companyB->id, ['name' => 'Piratée']));
        $this->assertForbiddenOrNotFound($this->asUserA()->postJson('/api/v1/companies/'.$this->companyB->id.'/suspend'));
        $this->assertForbiddenOrNotFound($this->asUserA()->deleteJson('/api/v1/companies/'.$this->companyB->id));

        // Un propriétaire marchand ne peut pas suspendre/supprimer/activer même sa propre entreprise (réservé plateforme).
        $this->asUserA()->postJson('/api/v1/companies/'.$this->companyA->id.'/suspend')->assertForbidden();
        $this->asUserA()->deleteJson('/api/v1/companies/'.$this->companyA->id)->assertForbidden();

        // GET /companies ne liste que les entreprises de l'utilisateur.
        $companies = $this->asUserA()->getJson('/api/v1/companies')->assertOk();
        $this->assertSame([$this->companyA->id], array_column($companies->json('data'), 'id'));

        $this->assertSame('Entreprise B', $this->companyB->fresh()->name);
    }

    public function test_users_are_isolated_by_company_memberships(): void
    {
        $this->asUserA()->getJson('/api/v1/users/'.$this->ownerB->id)->assertNotFound();
        $this->asUserA()->putJson('/api/v1/users/'.$this->ownerB->id, ['first_name' => 'Hack'])->assertNotFound();
        $this->asUserA()->postJson('/api/v1/users/'.$this->ownerB->id.'/block')->assertNotFound();
        $this->asUserA()->deleteJson('/api/v1/users/'.$this->ownerB->id)->assertNotFound();

        $list = $this->asUserA()->getJson('/api/v1/users')->assertOk();
        $this->assertSame([$this->ownerA->id], array_column($list->json('data'), 'id'));

        $this->assertNotSame('Hack', $this->ownerB->fresh()->first_name);
    }

    public function test_header_company_id_must_match_membership_and_route(): void
    {
        // En-tête ciblant B avec le token de A : 403.
        $this->assertForbiddenOrNotFound($this->asUserA(['X-Company-Id' => (string) $this->companyB->id])->getJson('/api/v1/payments'));

        // En-tête A avec URL B : incohérence → 403.
        $this->assertForbiddenOrNotFound(
            $this->asUserA(['X-Company-Id' => (string) $this->companyA->id])
                ->getJson('/api/v1/wallet/company/'.$this->companyB->id)
        );

        // Clé API de A + en-tête B : 403.
        $this->assertForbiddenOrNotFound($this->asKeyA(['X-Company-Id' => (string) $this->companyB->id])->getJson('/api/v1/payments'));

        // En-tête A cohérent : 200.
        $this->asUserA(['X-Company-Id' => (string) $this->companyA->id])->getJson('/api/v1/payments')->assertOk();
    }

    public function test_admin_dashboard_is_restricted_to_platform_accounts(): void
    {
        $this->asUserA()->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->asKeyA()->getJson('/api/v1/admin/dashboard')->assertForbidden();

        $superAdmin = User::factory()->superAdmin()->create();
        $token = $superAdmin->createToken('platform')->plainTextToken;

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/admin/dashboard')
            ->assertOk();
    }

    public function test_same_user_has_different_permissions_per_company(): void
    {
        // ownerA est merchant_owner dans A, mais simple viewer dans B.
        $viewerRole = Role::where('name', 'viewer')->firstOrFail();
        CompanyUser::create([
            'company_id' => $this->companyB->id,
            'user_id' => $this->ownerA->id,
            'role_id' => $viewerRole->id,
            'joined_at' => now(),
        ]);

        Payment::factory()->create(['company_id' => $this->companyB->id]);

        // Lecture autorisée dans B en tant que viewer (voit uniquement B).
        $listB = $this->asUserA(['X-Company-Id' => (string) $this->companyB->id])
            ->getJson('/api/v1/payments')
            ->assertOk();
        $this->assertCount(1, $listB->json('data'));

        // Écriture interdite dans B (viewer n'a pas create_payment).
        $this->asUserA(['X-Company-Id' => (string) $this->companyB->id])
            ->postJson('/api/v1/payments', ['amount' => 100, 'currency' => 'EUR'])
            ->assertForbidden();

        // Mais toujours autorisé dans A en tant que merchant_owner.
        $this->asUserA(['X-Company-Id' => (string) $this->companyA->id])
            ->postJson('/api/v1/payments', ['amount' => 100, 'currency' => 'EUR'])
            ->assertCreated();
    }

    public function test_eloquent_global_scope_filters_direct_and_indirect_models_and_resets(): void
    {
        $paymentA = Payment::factory()->create(['company_id' => $this->companyA->id, 'status' => PaymentStatus::SUCCESS->value]);
        $paymentB = Payment::factory()->create(['company_id' => $this->companyB->id, 'status' => PaymentStatus::SUCCESS->value]);

        Refund::create([
            'uuid' => (string) Str::uuid(), 'payment_id' => $paymentA->id,
            'reference' => 'RA1', 'amount' => 10, 'status' => RefundStatus::PENDING->value,
        ]);
        Refund::create([
            'uuid' => (string) Str::uuid(), 'payment_id' => $paymentB->id,
            'reference' => 'RB1', 'amount' => 10, 'status' => RefundStatus::PENDING->value,
        ]);

        $tenant = app(TenantContext::class);
        $this->assertFalse($tenant->shouldScope());

        $tenant->runForCompany($this->companyA, function () use ($paymentB): void {
            $this->assertNull(Payment::find($paymentB->id));
            $this->assertSame(1, Payment::count());
            $this->assertSame(1, Refund::count());
            $this->assertSame(['RA1'], Refund::pluck('reference')->all());
            $this->assertSame(1, Company::count());
            $this->assertSame(1, User::count());
            $this->assertSame(2, Payment::withoutTenancy()->count());
        });

        // Le contexte précédent est restauré : aucune fuite hors du callback.
        $this->assertFalse($tenant->shouldScope());
        $this->assertSame(2, Payment::count());
    }
}
