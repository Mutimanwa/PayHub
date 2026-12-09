<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Merchant\Models\Company;
use Database\Factories\ApiKeyFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiKeyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private ApiKey $apiKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::factory()->create();
        $this->apiKey = ApiKey::factory()->create([
            'company_id' => $this->company->id,
            'status' => 'active',
            'rate_limit' => 5,
        ]);
    }

    private function keyHeaders(): array
    {
        return [
            'X-PUBLIC-KEY' => $this->apiKey->public_key,
            'X-SECRET-KEY' => ApiKeyFactory::TEST_SECRET,
        ];
    }

    public function test_it_requires_api_key_for_protected_routes(): void
    {
        $this->getJson('/api/v1/providers')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Non authentifié']);
    }

    public function test_it_accepts_valid_api_key(): void
    {
        $this->withHeaders($this->keyHeaders())
            ->getJson('/api/v1/providers')
            ->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertHeader('X-Request-Id');
    }

    public function test_it_rejects_invalid_api_key(): void
    {
        $this->withHeaders([
            'X-PUBLIC-KEY' => 'pk_test_invalid_public_key',
            'X-SECRET-KEY' => 'invalid_secret',
        ])->getJson('/api/v1/providers')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Clé API invalide ou expirée']);
    }

    public function test_it_rejects_revoked_api_key(): void
    {
        $this->apiKey->update(['status' => 'revoked']);

        $this->withHeaders($this->keyHeaders())
            ->getJson('/api/v1/providers')
            ->assertStatus(401)
            ->assertJson(['success' => false, 'message' => 'Clé API invalide ou expirée']);
    }

    public function test_it_denies_api_key_without_required_scope(): void
    {
        $this->apiKey->update(['permissions' => ['view_payments']]);

        $this->withHeaders($this->keyHeaders())
            ->getJson('/api/v1/providers')
            ->assertStatus(403);
    }

    public function test_it_enforces_rate_limiting_per_api_key(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders($this->keyHeaders())
                ->getJson('/api/v1/providers')
                ->assertStatus(200);
        }

        $this->withHeaders($this->keyHeaders())
            ->getJson('/api/v1/providers')
            ->assertStatus(429);
    }
}
