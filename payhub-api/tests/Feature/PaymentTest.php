<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->company = Company::factory()->create();
        $this->user = User::factory()->create([
            'company_id' => $this->company->id,
        ]);
    }

    /** @test */
    public function it_can_create_a_payment()
    {
        $token = $this->user->createToken('test')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->postJson('/api/v1/payments', [
            'company_id' => $this->company->id,
            'amount' => 100.50,
            'currency' => 'EUR',
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'id',
                    'uuid',
                    'reference',
                    'amount',
                    'currency',
                    'status',
                    'customer',
                    'created_at',
                ],
            ])
            ->assertJson([
                'success' => true,
                'message' => 'Paiement créé avec succès.',
            ]);
    }

    /** @test */
    public function it_can_list_payments()
    {
        $token = $this->user->createToken('test')->plainTextToken;

        Payment::factory()->count(5)->create([
            'company_id' => $this->company->id,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/v1/payments?company_id=' . $this->company->id);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => [
                        'id',
                        'reference',
                        'amount',
                        'currency',
                        'status',
                        'customer',
                        'created_at',
                    ],
                ],
                'meta' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                ],
            ]);
    }

    /** @test */
    public function it_can_get_a_payment()
    {
        $token = $this->user->createToken('test')->plainTextToken;

        $payment = Payment::factory()->create([
            'company_id' => $this->company->id,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/v1/payments/' . $payment->id);

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'id',
                    'uuid',
                    'reference',
                    'amount',
                    'currency',
                    'status',
                    'customer',
                    'created_at',
                ],
            ]);
    }

    /** @test */
    public function it_returns_404_for_non_existent_payment()
    {
        $token = $this->user->createToken('test')->plainTextToken;

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
        ])->getJson('/api/v1/payments/99999');

        $response->assertStatus(404);
    }
}