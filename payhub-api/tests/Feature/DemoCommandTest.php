<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\Provider;
use App\Domain\Wallet\Models\Wallet;
use App\Shared\Enums\PaymentStatus;
use Database\Seeders\ProviderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `php artisan payhub:demo` : parcours sandbox complet sans réseau ni worker.
 */
class DemoCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // tests/TestCase.php ne seede aucun référentiel : la démo a besoin du PSP `fake`.
        $this->seed(ProviderSeeder::class);
    }

    public function test_demo_command_runs_the_full_sandbox_journey(): void
    {
        $this->artisan('payhub:demo', ['--amount' => 10000, '--currency' => 'BIF'])
            ->expectsOutputToContain('Entreprise de démonstration')
            ->expectsOutputToContain('X-PUBLIC-KEY: pk_test_')
            ->expectsOutputToContain('X-SECRET-KEY: sk_test_')
            ->expectsOutputToContain('Démonstration terminée')
            ->assertSuccessful();

        $company = Company::withoutTenancy()->where('email', 'demo@payhub.local')->firstOrFail();

        /** @var Payment $payment */
        $payment = Payment::withoutTenancy()->where('company_id', $company->id)->latest('id')->firstOrFail();

        $this->assertSame(PaymentStatus::SUCCESS, $payment->status);
        $this->assertSame(10000, (int) $payment->amount);
        $this->assertSame(250, (int) $payment->fee);
        $this->assertSame(9750, (int) $payment->net_amount);

        $wallet = Wallet::withoutTenancy()
            ->where('company_id', $company->id)
            ->where('currency', 'BIF')
            ->firstOrFail();

        $this->assertSame(9750, (int) $wallet->balance);

        // Deuxième exécution : aucune entreprise dupliquée, crédit limité au net du nouveau paiement.
        $this->artisan('payhub:demo', ['--amount' => '100', '--currency' => 'BIF'])->assertSuccessful();

        $second = Payment::withoutTenancy()->where('company_id', $company->id)->latest('id')->firstOrFail();

        $this->assertSame(1, Company::withoutTenancy()->where('email', 'demo@payhub.local')->count());
        $this->assertSame(100, (int) $second->amount);
        $this->assertSame(9750 + (int) $second->net_amount, (int) $wallet->refresh()->balance);
    }

    public function test_demo_command_requires_local_or_testing_environment(): void
    {
        app()->detectEnvironment(static fn (): string => 'production');

        try {
            $this->artisan('payhub:demo')->assertFailed();
            $this->assertNull(Company::withoutTenancy()->where('email', 'demo@payhub.local')->first());
        } finally {
            app()->detectEnvironment(static fn (): string => 'testing');
        }
    }

    public function test_demo_command_rejects_non_positive_amounts(): void
    {
        $this->artisan('payhub:demo', ['--amount' => '0'])->assertFailed();
    }

    public function test_demo_command_activates_the_fake_provider_when_needed(): void
    {
        $fake = Provider::query()->where('slug', 'fake')->firstOrFail();
        $fake->update(['status' => 'inactive']);
        $this->assertFalse($fake->refresh()->canProcessPayments());

        $this->artisan('payhub:demo')->assertSuccessful();

        $this->assertTrue($fake->refresh()->canProcessPayments(), 'La démonstration active le PSP sandbox.');
    }
}
