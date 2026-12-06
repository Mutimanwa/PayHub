<?php

namespace App\Application\Console\Commands;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Shared\Enums\PaymentEnvironment;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateTestData extends Command
{
    protected $signature = 'payhub:test-data {--count=10} {--company=1}';

    protected $description = 'Génère des paiements de démonstration (environnements local et testing uniquement)';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Cette commande est réservée aux environnements local et testing.');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('count'));
        $companyId = (int) $this->option('company');

        $company = Company::find($companyId);
        if (! $company) {
            $this->error("Entreprise #{$companyId} introuvable.");

            return self::FAILURE;
        }

        $companyProviders = CompanyProvider::with('provider')
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->get();

        if ($companyProviders->isEmpty()) {
            $this->error("Aucun fournisseur actif configuré pour l'entreprise #{$company->id}.");

            return self::FAILURE;
        }

        $this->info("Création de {$count} paiements de test pour {$company->name}...");

        $statuses = [
            PaymentStatus::CREATED,
            PaymentStatus::PENDING,
            PaymentStatus::PROCESSING,
            PaymentStatus::SUCCESS,
            PaymentStatus::FAILED,
        ];

        for ($i = 0; $i < $count; $i++) {
            $companyProvider = $companyProviders->random();
            $gross = Money::ofMinor(random_int(1000, 50000), 'EUR');
            $feeMoney = $gross->percentage((string) config('payhub.fees.default_percentage', '2.5'))
                ->add(Money::ofMinor(30, 'EUR'));
            $amount = $gross->minorAmount();
            $fee = $feeMoney->minorAmount();

            Payment::create([
                'uuid' => (string) Str::uuid(),
                'company_id' => $company->id,
                'provider_id' => $companyProvider->provider_id,
                'reference' => 'pay_'.Str::upper(Str::random(8)).'_'.time().$i,
                'amount' => $amount,
                'fee' => $fee,
                'net_amount' => $gross->subtract($feeMoney)->minorAmount(),
                'currency' => 'EUR',
                'environment' => PaymentEnvironment::SANDBOX,
                'status' => $statuses[array_rand($statuses)],
                'customer_name' => 'Test User '.$i,
                'customer_email' => "test{$i}@example.com",
                'customer_phone' => '+123456789'.$i,
                'created_at' => now()->subDays(rand(1, 30))->subHours(rand(1, 24)),
            ]);

            $this->output->write('.');
        }

        $this->newLine();
        $this->info('Données de test créées avec succès.');

        return self::SUCCESS;
    }
}
