<?php

/**
 * Service de gestion des configurations fournisseurs d'entreprise
 */

namespace App\Domain\Provider\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Repositories\CompanyProviderRepository;
use App\Domain\Provider\Repositories\ProviderRepository;
use App\Shared\Enums\ProviderHealthStatus;
use Illuminate\Validation\ValidationException;

class CompanyProviderService
{
    public function __construct(
        private readonly CompanyProviderRepository $companyProviderRepository,
        private readonly ProviderRepository $providerRepository
    ) {}

    /**
     * Configure un fournisseur pour une entreprise
     */
    public function configureProvider(Company $company, int $providerId, array $data): CompanyProvider
    {
        $provider = $this->providerRepository->findById($providerId);

        if (! $provider) {
            throw ValidationException::withMessages([
                'provider_id' => ['Le fournisseur spécifié n\'existe pas.'],
            ]);
        }

        // Vérifier si la configuration existe déjà
        $existing = $this->companyProviderRepository->getByCompanyAndProvider(
            $company->id,
            $providerId
        );

        if ($existing) {
            $credentials = $data['credentials'] ?? $existing->resolvedCredentials();

            $updated = $this->companyProviderRepository->update($existing, [
                'credentials' => $credentials,
                'mode' => $data['mode'] ?? $existing->mode,
                'status' => $data['status'] ?? $existing->status,
                'priority' => $data['priority'] ?? $existing->priority,
                'is_default' => $data['is_default'] ?? $existing->is_default,
            ]);
            $updated->syncCredentialDetail(is_array($credentials) ? $credentials : []);
            $updated->unsetRelation('credentialsDetail');

            if ($updated->is_default) {
                $this->clearDefaultProvider((int) $company->id, (int) $updated->id);
            }

            $this->probeHealthSafely($updated);

            return $updated->refresh();
        }

        // Créer une nouvelle configuration
        $configData = [
            'company_id' => $company->id,
            'provider_id' => $providerId,
            'credentials' => $data['credentials'] ?? [],
            'mode' => $data['mode'] ?? 'sandbox',
            'status' => $data['status'] ?? 'active',
            'priority' => $data['priority'] ?? 0,
            'is_default' => $data['is_default'] ?? false,
            'health_status' => ProviderHealthStatus::UNKNOWN->value,
        ];

        $companyProvider = $this->companyProviderRepository->create($configData);
        $companyProvider->syncCredentialDetail(is_array($configData['credentials']) ? $configData['credentials'] : []);

        // Si c'est le fournisseur par défaut, désactiver les autres
        if ($companyProvider->is_default) {
            $this->clearDefaultProvider($company->id, $companyProvider->id);
        }

        $this->probeHealthSafely($companyProvider);

        return $companyProvider->refresh();
    }

    /**
     * Sonde de santé initiale à la configuration (jamais dans une transaction SQL :
     * dans ce cas la configuration reste UNKNOWN et reste éligible jusqu'à la 1re sonde).
     */
    private function probeHealthSafely(CompanyProvider $companyProvider): void
    {
        if (! $companyProvider->isActive()) {
            return;
        }

        try {
            $this->checkProviderHealth($companyProvider);
        } catch (\LogicException) {
            // Transaction SQL ouverte chez l'appelant : la sonde sera faite par le scheduler.
        }
    }

    /**
     * Supprime la configuration d'un fournisseur pour une entreprise
     */
    public function unconfigureProvider(Company $company, int $providerId): void
    {
        $companyProvider = $this->companyProviderRepository->getByCompanyAndProvider(
            $company->id,
            $providerId
        );

        if (! $companyProvider) {
            throw ValidationException::withMessages([
                'provider_id' => ['Ce fournisseur n\'est pas configuré pour cette entreprise.'],
            ]);
        }

        // Vérifier que le fournisseur n'a pas de paiements récents
        $recentPayments = $companyProvider->provider->payments()
            ->where('company_id', $company->id)
            ->where('created_at', '>', now()->subMonths(1))
            ->count();

        if ($recentPayments > 0) {
            throw ValidationException::withMessages([
                'provider' => ['Impossible de supprimer un fournisseur qui a des paiements récents.'],
            ]);
        }

        $this->companyProviderRepository->delete($companyProvider);
    }

    /**
     * Définit le fournisseur par défaut d'une entreprise
     */
    public function setDefaultProvider(Company $company, int $providerId): void
    {
        $companyProvider = $this->companyProviderRepository->getByCompanyAndProvider(
            $company->id,
            $providerId
        );

        if (! $companyProvider || ! $companyProvider->isActive()) {
            throw ValidationException::withMessages([
                'provider_id' => ['Ce fournisseur n\'est pas disponible pour cette entreprise.'],
            ]);
        }

        // Mettre à jour le fournisseur comme étant par défaut
        $companyProvider->update(['is_default' => true]);

        // Désactiver les autres fournisseurs par défaut
        $this->clearDefaultProvider($company->id, $companyProvider->id);
    }

    /**
     * Supprime le statut par défaut de tous les fournisseurs sauf un
     */
    private function clearDefaultProvider(int $companyId, int $excludeId): void
    {
        CompanyProvider::where('company_id', $companyId)
            ->where('id', '!=', $excludeId)
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }

    /**
     * Récupère la configuration d'un fournisseur pour une entreprise
     */
    public function getCompanyProvider(Company $company, int $providerId): ?CompanyProvider
    {
        return $this->companyProviderRepository->getByCompanyAndProvider(
            $company->id,
            $providerId
        );
    }

    /**
     * Récupère toutes les configurations d'une entreprise
     */
    public function getCompanyProviders(Company $company): array
    {
        $providers = $this->companyProviderRepository->getByCompanyId($company->id);

        return $providers->map(function ($companyProvider) {
            return [
                'id' => $companyProvider->id,
                'provider' => $companyProvider->provider,
                'mode' => $companyProvider->mode,
                'status' => $companyProvider->status,
                'is_default' => $companyProvider->is_default,
                'health_status' => $companyProvider->health_status_label,
                'is_available' => $companyProvider->isAvailable(),
                'priority' => $companyProvider->priority,
                'last_health_check' => $companyProvider->last_health_check,
                // Ne jamais renvoyer les secrets PSP déchiffrés en lecture.
                'has_credentials' => $companyProvider->resolvedCredentials() !== [],
                'has_webhook_secret' => ! empty($companyProvider->getCredential('webhook_secret')),
            ];
        })->toArray();
    }

    /**
     * Vérifie la santé réelle d'un fournisseur via le driver M3 (hors transaction SQL).
     */
    public function checkProviderHealth(CompanyProvider $companyProvider): ProviderHealthStatus
    {
        try {
            app(ProviderManager::class)->assertOutsideTransaction();
            $provider = $companyProvider->provider ?? Provider::findOrFail((int) $companyProvider->provider_id);
            $healthy = app(ProviderManager::class)->forProvider($provider)->healthCheck($companyProvider);
            $status = $healthy ? ProviderHealthStatus::HEALTHY : ProviderHealthStatus::UNHEALTHY;
        } catch (\LogicException $e) {
            throw $e; // Appel dans une transaction SQL : ne pas confondre avec une panne PSP.
        } catch (\Throwable) {
            $status = ProviderHealthStatus::UNHEALTHY;
        }

        $this->companyProviderRepository->updateHealthStatus(
            $companyProvider->id,
            $status
        );

        return $status;
    }

    /**
     * Récupère le fournisseur actif avec la priorité la plus haute pour une entreprise
     */
    public function getPreferredProvider(Company $company, ?string $mode = null): ?CompanyProvider
    {
        $matchesMode = fn (CompanyProvider $cp): bool => $mode === null || $cp->mode === $mode;
        // HEALTHY/DEGRADED d'abord ; UNKNOWN (configuré mais jamais sondé, ex. endpoint
        // de santé indisponible) reste utilisable ; UNHEALTHY avéré est exclu.
        $eligible = static fn (CompanyProvider $cp): bool => $cp->isActive()
            && ($cp->isAvailable() || $cp->health_status === ProviderHealthStatus::UNKNOWN);

        $default = $this->companyProviderRepository->getDefaultByCompanyId($company->id);

        if ($default && $eligible($default) && $matchesMode($default) && $default->isAvailable()) {
            return $default;
        }

        $providers = $this->companyProviderRepository->getActiveByCompanyId($company->id);

        foreach ($providers as $provider) {
            if ($provider->isAvailable() && $provider->isActive() && $matchesMode($provider)) {
                return $provider;
            }
        }

        if ($default && $eligible($default) && $matchesMode($default)) {
            return $default;
        }

        foreach ($providers as $provider) {
            if ($eligible($provider) && $matchesMode($provider)) {
                return $provider;
            }
        }

        return null;
    }
}
