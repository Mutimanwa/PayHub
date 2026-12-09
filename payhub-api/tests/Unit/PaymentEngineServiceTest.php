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

    public function test_it_can_create_a_payment(): void
    {
        $company = Company::factory()->create();

        $data = [
            'company_id' => $company->id,
            'amount' => 10_050,
            'currency' => 'EUR',
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
        ];

        $payment = $this->paymentService->createPayment($data);

        $this->assertInstanceOf(Payment::class, $payment);
        $this->assertSame(10_050, $payment->amount);
        $this->assertSame(281, $payment->fee);
        $this->assertSame(9_769, $payment->net_amount);
        $this->assertEquals('EUR', $payment->currency);
        $this->assertEquals('John Doe', $payment->customer_name);
        $this->assertSame(PaymentStatus::CREATED, $payment->status);
        $this->assertDatabaseHas('payments', ['reference' => $payment->reference]);
    }

    public function test_it_generates_a_unique_reference(): void
    {
        $company = Company::factory()->create();

        $data = [
            'company_id' => $company->id,
            'amount' => 10_050,
        ];

        $payment1 = $this->paymentService->createPayment($data);
        $payment2 = $this->paymentService->createPayment($data);

        $this->assertNotEquals($payment1->reference, $payment2->reference);
    }

    public function test_it_can_get_a_payment_by_id(): void
    {
        $company = Company::factory()->create();

        $payment = Payment::factory()->create([
            'company_id' => $company->id,
        ]);

        $foundPayment = $this->paymentService->getPayment($payment->id);

        $this->assertEquals($payment->id, $foundPayment->id);
    }

    public function test_it_returns_null_for_non_existent_payment(): void
    {
        $payment = $this->paymentService->getPayment(99999);

        $this->assertNull($payment);
    }
}
