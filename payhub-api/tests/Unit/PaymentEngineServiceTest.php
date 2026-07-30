<?php

namespace Tests\Unit;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Shared\Enums\PaymentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentEngineServiceTest extends TestCase
{
    use RefreshDatabase;

    private PaymentEngineService $paymentService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->paymentService = app(PaymentEngineService::class);
    }

    /** @test */
    public function it_can_create_a_payment()
    {
        $company = Company::factory()->create();

        $data = [
            'company_id' => $company->id,
            'amount' => 100.50,
            'currency' => 'EUR',
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
        ];

        $payment = $this->paymentService->createPayment($data);

        $this->assertInstanceOf(Payment::class, $payment);
        $this->assertEquals(100.50, $payment->amount);
        $this->assertEquals('EUR', $payment->currency);
        $this->assertEquals('John Doe', $payment->customer_name);
        $this->assertEquals(PaymentStatus::CREATED->value, $payment->status);
        $this->assertDatabaseHas('payments', ['reference' => $payment->reference]);
    }

    /** @test */
    public function it_generates_a_unique_reference()
    {
        $company = Company::factory()->create();

        $data = [
            'company_id' => $company->id,
            'amount' => 100.50,
        ];

        $payment1 = $this->paymentService->createPayment($data);
        $payment2 = $this->paymentService->createPayment($data);

        $this->assertNotEquals($payment1->reference, $payment2->reference);
    }

    /** @test */
    public function it_can_get_a_payment_by_id()
    {
        $company = Company::factory()->create();
        
        $payment = Payment::factory()->create([
            'company_id' => $company->id,
        ]);

        $foundPayment = $this->paymentService->getPayment($payment->id);

        $this->assertEquals($payment->id, $foundPayment->id);
    }

    /** @test */
    public function it_returns_null_for_non_existent_payment()
    {
        $payment = $this->paymentService->getPayment(99999);

        $this->assertNull($payment);
    }
}