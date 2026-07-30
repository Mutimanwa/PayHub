<?php

/**
 * Repository pour les utilisateurs
 * Gère l'accès aux données des utilisateurs
 */
namespace App\Domain\Identity\Repositories;

use App\Domain\Identity\Models\User;
use App\Shared\Enums\UserStatus;
use Illuminate\Pagination\LengthAwarePaginator;

class UserRepository
{
    /**
     * Crée un nouvel utilisateur
     */
    public function create(array $data): User
    {
        return User::create($data);
    }

    /**
     * Trouve un utilisateur par son ID
     */
    public function findById(int $id): ?User
    {
        return User::find($id);
    }

    /**
     * Trouve un utilisateur par son UUID
     */
    public function findByUuid(string $uuid): ?User
    {
        return User::where('uuid', $uuid)->first();
    }

    /**
     * Trouve un utilisateur par son email
     */
    public function findByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    /**
     * Trouve un utilisateur par son token de réinitialisation
     */
    public function findByRememberToken(string $token): ?User
    {
        return User::where('remember_token', $token)->first();
    }

    /**
     * Liste les utilisateurs d'une entreprise avec pagination
     */
    public function paginateForCompany(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return User::forCompany($companyId)
            ->with(['role'])
            ->paginate($perPage);
    }

    /**
     * Liste les utilisateurs actifs
     */
    public function getActiveUsers(): array
    {
        return User::active()->get()->toArray();
    }

    /**
     * Met à jour un utilisateur
     */
    public function update(User $user, array $data): User
    {
        $user->fill($data);
        $user->save();
        
        return $user;
    }

    /**
     * Supprime un utilisateur
     */
    public function delete(User $user): bool
    {
        return $user->delete();
    }

    /**
     * Récupère les utilisateurs à notifier pour un événement
     */
    public function getUsersToNotify(string $event): array
    {
        // TODO: Implémenter la logique de notification
        return [];
    }

    /**
     * Vérifie si l'email est déjà utilisé
     */
    public function emailExists(string $email, ?int $excludeUserId = null): bool
    {
        $query = User::where('email', $email);
        
        if ($excludeUserId) {
            $query->where('id', '!=', $excludeUserId);
        }
        
        return $query->exists();
    }

    /**
     * Met à jour la date de dernière connexion
     */
    public function updateLastLogin(User $user): void
    {
        $user->updateLastLogin();
    }
}