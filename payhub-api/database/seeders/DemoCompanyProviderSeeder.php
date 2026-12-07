<?php

namespace Database\Seeders;

use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Models\ProviderCredential;
use App\Shared\Enums\ProviderHealthStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoCompanyProviderSeeder extends Seeder
{
    /**
     * Configure les PSP en mode sandbox sur l'entreprise de démonstration uniquement.
     */
    public function run(): void
    {
        $company = Company::where('email', 'company@payhub.com')->first();

        if (! $company) {
            return;
        }

        $providers = Provider::orderBy('priority')->get();

        foreach ($providers as $provider) {
            $companyProvider = CompanyProvider::firstOrCreate(
                ['company_id' => $company->id, 'provider_id' => $provider->id],
                [
                    'credentials' => [],
                    'mode' => 'sandbox',
                    'status' => 'active',
                    'priority' => $provider->priority,
                    'is_default' => $provider->slug === 'sandbox-fake',
                    'health_status' => ProviderHealthStatus::HEALTHY->value,
                ]
            );

            ProviderCredential::firstOrCreate(
                ['company_provider_id' => $companyProvider->id],
                [
                    'client_id' => 'sandbox_client_'.Str::random(8),
                    'client_secret' => 'sandbox_secret_'.Str::random(24),
                    'api_key' => 'sandbox_key_'.Str::random(16),
                    'api_secret' => 'sandbox_api_secret_'.Str::random(24),
                    'webhook_secret' => 'sandbox_webhook_'.Str::random(24),
                ]
            );
        }

        // Un seul fournisseur par défaut pour l'entreprise de démo (une seule requête UPDATE).
        $firstDefaultId = CompanyProvider::where('company_id', $company->id)
            ->where('is_default', true)
            ->min('id');

        if ($firstDefaultId !== null) {
            CompanyProvider::where('company_id', $company->id)
                ->where('is_default', true)
                ->where('id', '!=', $firstDefaultId)
                ->update(['is_default' => false]);
        }

        $this->command?->info('Fournisseurs sandbox configurés pour l\'entreprise de démonstration.');
    }
}
