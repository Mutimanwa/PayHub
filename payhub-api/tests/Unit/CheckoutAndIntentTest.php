<?php

namespace Tests\Unit;

use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Checkout\Services\CheckoutSessionService;
use App\Domain\Merchant\Models\Company;
use App\Domain\PaymentIntent\Models\PaymentIntent;
use App\Domain\PaymentIntent\Services\PaymentIntentService;
use App\Shared\Enums\CheckoutStatus;
use App\Shared\Enums\PaymentIntentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutAndIntentTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_checkout_session_and_its_payment(): void
    {
        $company = Company::factory()->create();

        $session = app(CheckoutSessionService::class)->createSession($company, [
            'amount' => 49.90,
            'currency' => 'EUR',
            'customer_email' => 'buyer@example.com',
            'success_url' => 'https://shop.example.com/success',
            'cancel_url' => 'https://shop.example.com/cancel',
        ]);

        $this->assertInstanceOf(CheckoutSession::class, $session);
        $this->assertSame(CheckoutStatus::CREATED, $session->status);
        $this->assertNotNull($session->payment_id);
        $this->assertNotEmpty($session->token);
        $this->assertDatabaseHas('checkout_sessions', ['id' => $session->id, 'company_id' => $company->id]);
        $this->assertDatabaseHas('payments', ['id' => $session->payment_id, 'company_id' => $company->id]);
    }

    public function test_it_creates_a_payment_intent_with_client_secret(): void
    {
        $company = Company::factory()->create();

        $intent = app(PaymentIntentService::class)->createIntent($company, [
            'amount' => 120.00,
            'currency' => 'EUR',
            'payment_method_types' => ['card'],
        ]);

        $this->assertInstanceOf(PaymentIntent::class, $intent);
        $this->assertSame(PaymentIntentStatus::CREATED, $intent->status);
        $this->assertStringStartsWith('pi_secret_', $intent->client_secret);
        $this->assertNotNull($intent->provider_id);
        $this->assertDatabaseHas('payment_intents', ['id' => $intent->id, 'company_id' => $company->id]);
    }
}
