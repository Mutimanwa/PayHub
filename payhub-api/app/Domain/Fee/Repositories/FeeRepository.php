<?php

/**
 * Repository pour les règles de frais
 */
namespace App\Domain\Fee\Repositories;

use App\Domain\Fee\Models\FeeRule;
use App\Shared\Enums\FeeType;
use Illuminate\Support\Collection;

class FeeRepository
{
    /**
     * Crée une nouvelle règle de frais
     */
    public function create(array $data): FeeRule
    {
        return FeeRule::create($data);
    }

    /**
     * Trouve une règle par son ID
     */
    public function findById(int $id): ?FeeRule
    {
        return FeeRule::find($id);
    }

    /**
     * Récupère les règles d'une entreprise
     */
    public function getByCompanyId(int $companyId): Collection
    {
        return FeeRule::forCompany($companyId)
            ->active()
            ->get();
    }

    /**
     * Récupère les règles par fournisseur
     */
    public function getByProviderId(int $providerId): Collection
    {
        return FeeRule::forProvider($providerId)
            ->active()
            ->get();
    }

    /**
     * Récupère une règle spécifique
     */
    public function getSpecificRule(int $companyId, int $providerId, string $type): ?FeeRule
    {
        return FeeRule::forCompany($companyId)
            ->forProvider($providerId)
            ->byType($type)
            ->active()
            ->first();
    }

    /**
     * Récupère la règle par défaut pour un type
     */
    public function getDefaultRule(string $type): ?FeeRule
    {
        return FeeRule::whereNull('company_id')
            ->whereNull('provider_id')
            ->byType($type)
            ->active()
            ->first();
    }

    /**
     * Met à jour une règle
     */
    public function update(FeeRule $rule, array $data): FeeRule
    {
        $rule->fill($data);
        $rule->save();

        return $rule;
    }

    /**
     * Supprime une règle
     */
    public function delete(FeeRule $rule): bool
    {
        return $rule->delete();
    }

    /**
     * Active une règle
     */
    public function activate(int $id): void
    {
        FeeRule::where('id', $id)->update(['is_active' => true]);
    }

    /**
     * Désactive une règle
     */
    public function deactivate(int $id): void
    {
        FeeRule::where('id', $id)->update(['is_active' => false]);
    }
}