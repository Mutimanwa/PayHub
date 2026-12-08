<?php

declare(strict_types=1);

namespace App\Application\Console\Commands;

use App\Domain\Identity\Services\ApiKeyService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Wallet\Models\Wallet;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Démonstration sandbox de bout en bout (`php artisan payhub:demo`).
 *
 * Enchaîne, sans réseau et sur le PSP `fake` : entreprise de démonstration → clés
 * `pk_test_`/`sk_test_` (affichées une seule fois) → paiement → webhook PSP signé →
 * crédit du wallet net de frais. Refusé dès que l'application n'est pas en
 * `local`/`testing`, sauf `--force` explicite.
 */
class DemoCommand extends Command
{
    protected $signature = 'payhub:demo
        {--amount=10000 : Montant en unités mineures}
        {--currency=BIF : Devise ISO 4217}
        {--force : Autoriser l\'exécution hors local/testing}';

    protected $description = 'Démonstration sandbox : entreprise, clés API, paiement et webhook signé jusqu\'au crédit du wallet';

    public function handle(
        PaymentEngineService $engine,
        ApiKeyService $apiKeyService,
        TenantContext $tenant,
    ): int {
        if (! app()->environment(['local', 'testing']) && ! $this->option('force')) {
            $this->error('Commande réservée à local/testing (utiliser --force en connaissance de cause).');

            return self::FAILURE;
        }

        $amount = (int) $this->option('amount');
        $currency = strtoupper((string) $this->option('currency'));

        if ($amount < 1) {
            $this->error('Le montant doit être un entier positif en unités mineures.');

            return self::FAILURE;
        }

        $provider = Provider::where('slug', 'fake')->first();
        if ($provider === null) {
            $this->error('PSP « fake » absent : exécuter `php artisan db:seed --class=ProviderSeeder`.');

            return self::FAILURE;
        }

        /** @var Company $company */
        $company = Company::withoutTenancy()->firstOrCreate(
            ['email' => 'demo@payhub.local'],
            [
                'name' => 'Démo PayHub',
                'status' => 'active',
                'default_currency' => 'BIF',
                'country' => 'BI',
                'timezone' => 'Africa/Bujumbura',
            ],
        );

        $company->forceFill(['status' => 'active'])->save();

        // Le PSP `fake` est livré `inactive` : la démonstration sandbox l'active localement.
        if (! $provider->canProcessPayments()) {
            $provider->update(['status' => 'active']);
            $this->warn('PSP « fake » activé pour la démonstration sandbox.');
        }

        // Configuration PSP sandbox du marchand (secret de webhook factice, jamais journalisé).
        CompanyProvider::withoutTenancy()->firstOrCreate(
            ['company_id' => $company->id, 'provider_id' => $provider->id],
            [
                'mode' => 'sandbox',
                'status' => 'active',
                'is_default' => true,
                'credentials' => ['webhook_secret' => 'whsec_demo_sandbox_'.substr(hash('sha256', (string) $company->id), 0, 24)],
            ],
        );

        $keys = $tenant->runForCompany(
            $company,
            fn (): array => $apiKeyService->createApiKey($company, ['name' => 'Démo sandbox', 'environment' => 'test']),
        );

        $this->newLine();
        $this->info('1. Entreprise de démonstration : '.$company->name.' (id '.$company->id.')');
        $this->line('2. Clés API (affichées une seule fois) :');
        $this->line('   X-PUBLIC-KEY: '.$keys['api_key']->public_key);
        $this->line('   X-SECRET-KEY: '.$keys['secret_key']);

        $result = $tenant->runForCompany($company, function () use ($engine, $company, $provider, $amount, $currency): array {
            $payment = $engine->createPayment([
                'company_id' => $company->id,
                'provider_id' => $provider->id,
                'amount' => $amount,
                'currency' => $currency,
                'customer_name' => 'Client démo',
                'customer_email' => 'client@demo.payhub.local',
                // Clé unique par exécution : deux démonstrations dans la même seconde
                // doivent créer deux paiements distincts, jamais un conflit d'idempotence.
                'idempotency_key' => 'demo-'.Str::uuid(),
                'environment' => 'sandbox',
            ]);

            return ['payment' => $engine->processPayment($payment)];
        });

        /** @var Payment $payment */
        $payment = $result['payment'];
        $this->line('3. Paiement '.$payment->reference.' créé puis initié : statut '.$payment->status->value);

        if ($payment->provider_transaction_id === null) {
            $this->warn('   Aucun identifiant PSP : la démonstration s\'arrête avant la confirmation.');

            return self::SUCCESS;
        }

        // Traitement synchrone : la démonstration doit montrer le crédit du wallet immédiatement,
        // sans exiger un worker de queue en arrière-plan.
        config(['queue.default' => 'sync']);

        // Webhook PSP signé (HMAC ±300 s), ingéré puis traité par `ProcessProviderWebhook`.
        $this->call('payhub:simulate-webhook', [
            'payment' => $payment->id,
            '--status' => 'success',
        ]);

        $payment->refresh();
        $wallet = Wallet::withoutTenancy()
            ->where('company_id', $company->id)
            ->where('currency', $currency)
            ->first();

        $this->newLine();
        $this->line('4. Après webhook : statut '.$payment->status->value.' · brut '.$payment->amount.' · frais '.$payment->fee.' · net '.$payment->net_amount.' '.$currency);

        if ($wallet !== null) {
            $this->line('5. Wallet '.$currency.' : solde '.$wallet->balance.', dont '.$wallet->frozen_amount.' gelé(s)');
        }

        $this->newLine();
        $this->info('Démonstration terminée. Explorer l\'API : GET /api/v1/wallet/company/'.$company->id.'/'.$currency);

        return self::SUCCESS;
    }
}
