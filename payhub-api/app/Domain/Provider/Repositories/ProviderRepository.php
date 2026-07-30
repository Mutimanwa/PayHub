<?php

/**
 * Repository pour les fournisseurs
 */
namespace App\Domain\Provider\Repositories;

use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\ProviderStatus;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ProviderRepository
{
    /**
     * Crée un nouveau fournisseur
     */
    public function create(array $data): Provider
    {
        return Provider::create($data);
    }

    /**
     * Trouve un fournisseur par son ID
     */
    public function findById(int $id): ?Provider
    {
        return Provider::find($id);
    }

    /**
     * Trouve un fournisseur par son slug
     */
    public function findBySlug(string $slug): ?Provider
    {
        return Provider::where('slug', $slug)->first();
    }

    /**
     * Liste tous les fournisseurs avec pagination
     */
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return Provider::with('methods')
            ->orderBy('priority', 'asc')
            ->paginate($perPage);
    }

    /**
     * Liste les fournisseurs actifs
     */
    public function getActiveProviders(): Collection
    {
        return Provider::active()
            ->with('methods')
            ->orderBy('priority', 'asc')
            ->get();
    }

    /**
     * Liste les fournisseurs par type
     */
    public function getByType(string $type): Collection
    {
        return Provider::ofType($type)
            ->active()
            ->get();
    }

    /**
     * Liste les fournisseurs supportant les remboursements
     */
    public function getProvidersSupportingRefund(): Collection
    {
        return Provider::supportsRefund()
            ->active()
            ->get();
    }

    /**
     * Met à jour un fournisseur
     */
    public function update(Provider $provider, array $data): Provider
    {
        $provider->fill($data);
        $provider->save();

        return $provider;
    }

    /**
     * Supprime un fournisseur
     */
    public function delete(Provider $provider): bool
    {
        return $provider->delete();
    }

    /**
     * Vérifie si un slug existe déjà
     */
    public function slugExists(string $slug, ?int $excludeProviderId = null): bool
    {
        $query = Provider::where('slug', $slug);

        if ($excludeProviderId) {
            $query->where('id', '!=', $excludeProviderId);
        }

        return $query->exists();
    }

    /**
     * Récupère le fournisseur par défaut (priorité la plus basse)
     */
    public function getDefaultProvider(): ?Provider
    {
        return Provider::active()
            ->orderBy('priority', 'asc')
            ->first();
    }
}