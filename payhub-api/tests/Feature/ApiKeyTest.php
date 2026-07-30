<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Merchant\Models\Company;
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
        ]);
    }

    /** @test */
    public function it_requires_api_key_for_protected_routes()
    {
        $response = $this->getJson('/api/v1/providers');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Non authentifié',
            ]);
    }

    /** @test */
    public function it_accepts_valid_api_key()
    {
        $response = $this->withHeaders([
            'X-PUBLIC-KEY' => $this->apiKey->public_key,
            'X-SECRET-KEY' => 'test_secret', // À adapter avec la vraie clé
        ])->getJson('/api/v1/providers');

        $response->assertStatus(200);
    }

    /** @test */
    public function it_rejects_invalid_api_key()
    {
        $response = $this->withHeaders([
            'X-PUBLIC-KEY' => 'invalid_public_key',
            'X-SECRET-KEY' => 'invalid_secret',
        ])->getJson('/api/v1/providers');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Clé API invalide ou expirée',
            ]);
    }

    /** @test */
    public function it_rejects_revoked_api_key()
    {
        $this->apiKey->update(['status' => 'revoked']);

        $response = $this->withHeaders([
            'X-PUBLIC-KEY' => $this->apiKey->public_key,
            'X-SECRET-KEY' => 'test_secret',
        ])->getJson('/api/v1/providers');

        $response->assertStatus(401)
            ->assertJson([
                'success' => false,
                'message' => 'Clé API invalide ou expirée',
            ]);
    }

    /** @test */
    public function it_enforces_rate_limiting()
    {
        // Faire plusieurs requêtes rapidement
        for ($i = 0; $i < 101; $i++) {
            $response = $this->withHeaders([
                'X-PUBLIC-KEY' => $this->apiKey->public_key,
                'X-SECRET-KEY' => 'test_secret',
            ])->getJson('/api/v1/providers');

            if ($i >= 100) {
                $response->assertStatus(429);
            }
        }
    }
}