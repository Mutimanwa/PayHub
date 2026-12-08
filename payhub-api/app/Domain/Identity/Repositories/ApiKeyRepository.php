<?php

/**
 * Repository pour les clés API
 * Gère l'accès aux données des clés API
 */

namespace App\Domain\Identity\Repositories;

use App\Domain\Identity\Models\ApiKey;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ApiKeyRepository
{
    /**
     * Crée une nouvelle clé API
     */
    public function create(array $data): ApiKey
    {
        return ApiKey::create($data);
    }

    /**
     * Trouve une clé API par son ID
     */
    public function findById(int $id): ?ApiKey
    {
        return ApiKey::find($id);
    }

    /**
     * Trouve une clé API par sa clé publique
     */
    public function findByPublicKey(string $publicKey): ?ApiKey
    {
        // La résolution d'identité d'une clé ne doit jamais dépendre d'un tenant préexistant.
        return ApiKey::withoutTenancy()->where('public_key', $publicKey)->first();
    }

    /**
     * Liste les clés API d'une entreprise avec pagination
     */
    public function paginateForCompany(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return ApiKey::where('company_id', $companyId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Liste les clés API actives
     */
    public function getActiveKeys(): Collection
    {
        return ApiKey::active()->notExpired()->get();
    }

    /**
     * Met à jour une clé API
     */
    public function update(ApiKey $apiKey, array $data): ApiKey
    {
        $apiKey->fill($data);
        $apiKey->save();

        return $apiKey;
    }

    /**
     * Supprime une clé API
     */
    public function delete(ApiKey $apiKey): bool
    {
        return $apiKey->delete();
    }

    /**
     * Révoke une clé API
     */
    public function revoke(ApiKey $apiKey): void
    {
        $apiKey->revoke();
    }

    /**
     * Marque une clé API comme utilisée
     */
    public function markAsUsed(ApiKey $apiKey): void
    {
        $apiKey->markAsUsed();
    }

    /**
     * Vérifie si une clé publique existe déjà
     */
    public function publicKeyExists(string $publicKey): bool
    {
        return ApiKey::where('public_key', $publicKey)->exists();
    }
}
