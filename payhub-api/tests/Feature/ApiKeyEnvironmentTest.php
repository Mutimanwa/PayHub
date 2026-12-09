<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Infrastructure\PaymentProviders\Fake\FakeGateway;
use Database\Factories\ApiKeyFactory;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiKeyEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Provider $sandboxProvider;

    private Provider $liveProvider;

    protected function setUp(): void
    {
        parent::setUp();
        (new RolePermissionSeeder)->run();

        $this->company = Company::factory()->create();
        $owner = User::factory()->create(['company_id' => $this->company->id, 'role_id' => null]);
        CompanyUser::where('company_id', $this->company->id)->where('user_id', $owner->id)->delete();
        CompanyUser::create([
            'company_id' => $this->company->id,
            'user_id' => $owner->id,
            'role_id' => Role::where('name', 'merchant_owner')->value('id'),
            'joined_at' => now(),
        ]);

        $this->sandboxProvider = Provider::where('slug', 'sandbox-fake')->firstOrFail();
        // Driver de test explicite (M3) : aucun slug arbitraire n'est accepté sans driver enregistré.
        $this->liveProvider = Provider::factory()->create([
            'name' => 'Fake Live',
            'slug' => 'live-fake',
            'config_schema' => ['driver' => FakeGateway::class],
        ]);

        CompanyProvider::factory()->create([
            'company_id' => $this->company->id,
            'provider_id' => $this->liveProvider->id,
            'mode' => 'production',
            'is_default' => true,
        ]);
    }

    private function withKey(ApiKey $key, string $secret): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'X-PUBLIC-KEY' => $key->public_key,
            'X-SECRET-KEY' => $secret,
        ]);
    }

    public function test_server_to_server_api_key_works_standalone_and_forces_sandbox_environment(): void
    {
        $key = ApiKey::factory()->create(['company_id' => $this->company->id]);

        // Fonctionne sans aucune session Sanctum.
        $this->withKey($key, ApiKeyFactory::TEST_SECRET)
            ->getJson('/api/v1/providers')
            ->assertOk()
            ->assertHeader('X-Request-Id');

        // Par défaut : paiement sandbox routé sur le PSP sandbox de l'entreprise.
        $created = $this->withKey($key, ApiKeyFactory::TEST_SECRET)
            ->postJson('/api/v1/payments', ['amount' => 2500, 'currency' => 'EUR'])
            ->assertCreated();

        $payment = Payment::withoutTenancy()->findOrFail($created->json('data.id'));
        $this->assertSame($this->company->id, $payment->company_id);
        $this->assertSame('sandbox', $payment->environment->value);
        $this->assertSame($this->sandboxProvider->id, $payment->provider_id);

        // Une clé test ne peut pas initier un paiement production (même en le demandant).
        $this->withKey($key, ApiKeyFactory::TEST_SECRET)
            ->postJson('/api/v1/payments', ['amount' => 2500, 'currency' => 'EUR', 'environment' => 'production'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['environment']);
    }

    public function test_live_api_key_routes_only_to_production_providers(): void
    {
        $liveKey = ApiKey::factory()->production()->create(['company_id' => $this->company->id]);

        $created = $this->withKey($liveKey, ApiKeyFactory::testLiveSecret())
            ->postJson('/api/v1/payments', ['amount' => 9900, 'currency' => 'EUR', 'environment' => 'production'])
            ->assertCreated();

        $payment = Payment::withoutTenancy()->findOrFail($created->json('data.id'));
        $this->assertSame('production', $payment->environment->value);
        $this->assertSame($this->liveProvider->id, $payment->provider_id);

        // Clé live + PSP explicitement sandbox → rejeté (422 provider_id).
        $this->withKey($liveKey, ApiKeyFactory::testLiveSecret())
            ->postJson('/api/v1/payments', [
                'amount' => 9900,
                'currency' => 'EUR',
                'provider_id' => $this->sandboxProvider->id,
            ])
            ->assertUnprocessable();
    }

    public function test_invalid_revoked_expired_and_wrong_prefix_secrets_are_rejected(): void
    {
        $key = ApiKey::factory()->create(['company_id' => $this->company->id]);

        $this->withKey($key, 'sk_test_wrong')->getJson('/api/v1/providers')->assertUnauthorized();

        // Préfixe live sur une clé sandbox : refusé même si le hash correspondait.
        $mismatchedPrefix = ApiKey::factory()->create([
            'company_id' => $this->company->id,
            'secret_hash' => Hash::make(ApiKeyFactory::testLiveSecret()),
        ]);
        $this->withKey($mismatchedPrefix, ApiKeyFactory::testLiveSecret())->getJson('/api/v1/providers')->assertUnauthorized();

        $revoked = ApiKey::factory()->revoked()->create(['company_id' => $this->company->id]);
        $this->withKey($revoked, ApiKeyFactory::TEST_SECRET)->getJson('/api/v1/providers')->assertUnauthorized();

        $expired = ApiKey::factory()->create([
            'company_id' => $this->company->id,
            'expires_at' => now()->subMinute(),
        ]);
        $this->withKey($expired, ApiKeyFactory::TEST_SECRET)->getJson('/api/v1/providers')->assertUnauthorized();

        // Clé liée à une entreprise suspendue : refusée par ResolveTenant.
        $suspendedCompany = Company::factory()->suspended()->create();
        $suspendedKey = ApiKey::factory()->create(['company_id' => $suspendedCompany->id]);
        $blocked = $this->withKey($suspendedKey, ApiKeyFactory::TEST_SECRET)
            ->postJson('/api/v1/payments', ['amount' => 100, 'currency' => 'EUR']);
        $this->assertContains($blocked->status(), [401, 403], $blocked->getContent());
    }

    public function test_bearer_token_takes_precedence_and_never_mixes_with_foreign_api_key_headers(): void
    {
        // Si un Bearer token est envoyé EN MÊME TEMPS que les clés d'une autre entreprise,
        // VerifyApiKeyMiddleware ne doit pas laisser la clé écraser l'identité du Bearer.
        $otherCompany = Company::factory()->create();
        $foreignKey = ApiKey::factory()->create(['company_id' => $otherCompany->id]);

        $owner = User::withoutTenancy()->where('company_id', $this->company->id)->firstOrFail();
        $token = $owner->createToken('web')->plainTextToken;

        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-PUBLIC-KEY' => $foreignKey->public_key,
            'X-SECRET-KEY' => ApiKeyFactory::TEST_SECRET,
        ])->postJson('/api/v1/payments', [
            'company_id' => $this->company->id,
            'amount' => 1000,
            'currency' => 'EUR',
        ])->assertCreated();

        $this->assertSame(1, Payment::withoutTenancy()->where('company_id', $this->company->id)->count());
        $this->assertSame(0, Payment::withoutTenancy()->where('company_id', $otherCompany->id)->count());
    }
}
