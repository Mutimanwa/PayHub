<?php

/**
 * Service de gestion des fournisseurs
 */

namespace App\Domain\Provider\Services;

use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Repositories\ProviderRepository;
use App\Shared\Enums\ProviderStatus;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProviderService
{
    public function __construct(
        private readonly ProviderRepository $providerRepository
    ) {}

    /**
     * Crée un nouveau fournisseur
     */
    public function createProvider(array $data): Provider
    {
        // Générer le slug si non fourni
        if (! isset($data['slug'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        // Vérifier que le slug n'est pas déjà utilisé
        if ($this->providerRepository->slugExists($data['slug'])) {
            throw ValidationException::withMessages([
                'slug' => ['Ce slug est déjà utilisé.'],
            ]);
        }

        // Définir le statut par défaut
        $data['status'] = $data['status'] ?? ProviderStatus::ACTIVE->value;

        return $this->providerRepository->create($data);
    }

    /**
     * Met à jour un fournisseur
     */
    public function updateProvider(Provider $provider, array $data): Provider
    {
        // Vérifier que le slug n'est pas déjà utilisé
        if (isset($data['slug']) && $this->providerRepository->slugExists($data['slug'], $provider->id)) {
            throw ValidationException::withMessages([
                'slug' => ['Ce slug est déjà utilisé.'],
            ]);
        }

        return $this->providerRepository->update($provider, $data);
    }

    /**
     * Active un fournisseur
     */
    public function activateProvider(Provider $provider): void
    {
        if ($provider->status === ProviderStatus::ACTIVE) {
            throw ValidationException::withMessages([
                'status' => ['Le fournisseur est déjà actif.'],
            ]);
        }

        $provider->update(['status' => ProviderStatus::ACTIVE->value]);
    }

    /**
     * Désactive un fournisseur
     */
    public function deactivateProvider(Provider $provider, ?string $reason = null): void
    {
        if ($provider->status === ProviderStatus::INACTIVE) {
            throw ValidationException::withMessages([
                'status' => ['Le fournisseur est déjà inactif.'],
            ]);
        }

        $provider->update(['status' => ProviderStatus::INACTIVE->value]);

        // TODO: Journaliser l'action
        // TODO: Notifier les entreprises utilisant ce fournisseur
    }

    /**
     * Met en maintenance un fournisseur
     */
    public function setMaintenanceMode(Provider $provider, ?string $reason = null): void
    {
        $provider->update([
            'status' => ProviderStatus::MAINTENANCE->value,
        ]);

        // TODO: Notifier les entreprises
    }

    /**
     * Supprime un fournisseur
     */
    public function deleteProvider(Provider $provider): bool
    {
        // Vérifier que le fournisseur n'a pas de paiements récents
        $recentPayments = $provider->payments()
            ->where('created_at', '>', now()->subMonths(3))
            ->count();

        if ($recentPayments > 0) {
            throw ValidationException::withMessages([
                'provider' => ['Impossible de supprimer un fournisseur qui a des paiements récents.'],
            ]);
        }

        return $this->providerRepository->delete($provider);
    }

    /**
     * Récupère les fournisseurs disponibles pour une entreprise
     */
    public function getAvailableProvidersForCompany(int $companyId): array
    {
        $providers = $this->providerRepository->getActiveProviders();
        $companyProviders = CompanyProvider::where('company_id', $companyId)
            ->pluck('provider_id')
            ->toArray();

        return $providers->map(function ($provider) use ($companyProviders) {
            return [
                'provider' => $provider,
                'is_configured' => in_array($provider->id, $companyProviders),
            ];
        })->toArray();
    }

    /**
     * Récupère les statistiques d'un fournisseur
     */
    public function getProviderStats(int $providerId): array
    {
        $provider = $this->providerRepository->findById($providerId);

        if (! $provider) {
            throw new \InvalidArgumentException('Fournisseur non trouvé.');
        }

        $totalPayments = $provider->payments()->count();
        $successfulPayments = $provider->payments()
            ->where('status', 'success')
            ->count();

        return [
            'total_payments' => $totalPayments,
            'successful_payments' => $successfulPayments,
            'success_rate' => $totalPayments > 0
                ? round(($successfulPayments / $totalPayments) * 100, 2)
                : 0,
            'total_amount' => $provider->payments()
                ->where('status', 'success')
                ->sum('amount'),
            'total_fees' => $provider->payments()
                ->where('status', 'success')
                ->sum('fee'),
            'companies_count' => $provider->companyProviders()->count(),
        ];
    }
}
