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

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::factory()->create();
        $this->user = User::factory()->create(['company_id' => $this->company->id]);
        $this->token = $this->user->createToken('test')->plainTextToken;
    }

    public function test_it_can_create_a_payment(): void
    {
        $response = $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
            ->postJson('/api/v1/payments', [
                'company_id' => $this->company->id,
                'amount' => 10_050,
                'currency' => 'EUR',
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.amount', 10050)
            ->assertJsonPath('data.fee', 281)
            ->assertJsonPath('data.net_amount', 9769)
            ->assertJsonPath('data.amount_formatted', "100,50\u{00A0}EUR")
            ->assertJsonStructure([
                'success',
                'message',
                'data' => ['id', 'uuid', 'reference', 'amount', 'currency', 'status', 'customer', 'created_at'],
            ])
            ->assertJson([
                'success' => true,
                'message' => 'Paiement créé avec succès.',
            ]);

        $this->assertDatabaseHas('payments', ['company_id' => $this->company->id, 'customer_email' => 'john@example.com']);
    }

    public function test_it_can_list_payments(): void
    {
        Payment::factory()->count(5)->create(['company_id' => $this->company->id]);

        $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
            ->getJson('/api/v1/payments?company_id='.$this->company->id)
            ->assertStatus(200)
            ->assertJsonCount(5, 'data')
            ->assertJsonStructure([
                'success',
                'data' => [
                    '*' => ['id', 'reference', 'amount', 'currency', 'status', 'customer', 'created_at'],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }

    public function test_it_can_get_a_payment(): void
    {
        $payment = Payment::factory()->create(['company_id' => $this->company->id]);

        $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
            ->getJson('/api/v1/payments/'.$payment->id)
            ->assertStatus(200)
            ->assertJsonPath('data.id', $payment->id)
            ->assertJsonStructure([
                'success',
                'data' => ['id', 'uuid', 'reference', 'amount', 'currency', 'status', 'customer', 'created_at'],
            ]);
    }

    public function test_it_returns_404_for_non_existent_payment(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
            ->getJson('/api/v1/payments/99999')
            ->assertStatus(404)
            ->assertJson(['success' => false]);
    }

    public function test_it_returns_validation_error_for_invalid_amount(): void
    {
        $this->withHeaders(['Authorization' => 'Bearer '.$this->token])
            ->postJson('/api/v1/payments', [
                'company_id' => $this->company->id,
                'amount' => -10,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }
}
