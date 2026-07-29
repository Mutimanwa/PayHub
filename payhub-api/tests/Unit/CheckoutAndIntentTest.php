<?php

namespace Tests\Unit;

use App\Domain\Checkout\Services\CheckoutSessionService;
use App\Domain\PaymentIntent\Services\PaymentIntentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutAndIntentTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_session_service_can_create_a_session(): void
    {
        $service = new CheckoutSessionService();

        $session = $service->createSession([
            'company_id' => 1,
            'payment_id' => 2,
            'amount' => 100,
            'currency' => 'XOF',
            'status' => 'pending',
        ]);

        $this->assertNotNull($session->id);
        $this->assertSame('pending', $session->status);
    }

    public function test_payment_intent_service_can_create_an_intent(): void
    {
        $service = new PaymentIntentService();

        $intent = $service->createIntent([
            'company_id' => 1,
            'payment_id' => 2,
            'amount' => 100,
            'currency' => 'XOF',
            'status' => 'requires_payment_method',
        ]);

        $this->assertNotNull($intent->id);
        $this->assertSame('requires_payment_method', $intent->status);
    }
}
