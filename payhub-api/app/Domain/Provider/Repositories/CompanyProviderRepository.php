<?php

/**
 * Repository pour les configurations fournisseurs d'entreprise
 */

namespace App\Domain\Provider\Repositories;

use App\Domain\Provider\Models\CompanyProvider;
use App\Shared\Enums\ProviderHealthStatus;
use Illuminate\Support\Collection;

class CompanyProviderRepository
{
    /**
     * Crée une nouvelle configuration
     */
    public function create(array $data): CompanyProvider
    {
        return CompanyProvider::create($data);
    }

    /**
     * Trouve une configuration par son ID
     */
    public function findById(int $id): ?CompanyProvider
    {
        return CompanyProvider::with(['provider', 'company'])
            ->find($id);
    }

    /**
     * Récupère les configurations d'une entreprise
     */
    public function getByCompanyId(int $companyId): Collection
    {
        return CompanyProvider::where('company_id', $companyId)
            ->with('provider')
            ->orderBy('priority', 'asc')
            ->get();
    }

    /**
     * Récupère les configurations actives d'une entreprise
     */
    public function getActiveByCompanyId(int $companyId): Collection
    {
        return CompanyProvider::where('company_id', $companyId)
            ->where('status', 'active')
            ->with('provider')
            ->orderBy('priority', 'asc')
            ->get();
    }

    /**
     * Récupère la configuration par défaut d'une entreprise
     */
    public function getDefaultByCompanyId(int $companyId): ?CompanyProvider
    {
        return CompanyProvider::where('company_id', $companyId)
            ->where('is_default', true)
            ->where('status', 'active')
            ->with('provider')
            ->first();
    }

    /**
     * Récupère une configuration par entreprise et fournisseur
     */
    public function getByCompanyAndProvider(int $companyId, int $providerId): ?CompanyProvider
    {
        return CompanyProvider::where('company_id', $companyId)
            ->where('provider_id', $providerId)
            ->first();
    }

    /**
     * Met à jour une configuration
     */
    public function update(CompanyProvider $companyProvider, array $data): CompanyProvider
    {
        $companyProvider->fill($data);
        $companyProvider->save();

        return $companyProvider;
    }

    /**
     * Supprime une configuration
     */
    public function delete(CompanyProvider $companyProvider): bool
    {
        return $companyProvider->delete();
    }

    /**
     * Met à jour le statut de santé
     */
    public function updateHealthStatus(int $id, ProviderHealthStatus $status): void
    {
        CompanyProvider::where('id', $id)->update([
            'health_status' => $status,
            'last_health_check' => now(),
        ]);
    }

    /**
     * Active une configuration
     */
    public function activate(int $id): void
    {
        CompanyProvider::where('id', $id)->update(['status' => 'active']);
    }

    /**
     * Désactive une configuration
     */
    public function deactivate(int $id): void
    {
        CompanyProvider::where('id', $id)->update(['status' => 'inactive']);
    }
}
