<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Models\User;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    use HandlesAuthorization;

    /**
     * Vérifie si l'utilisateur peut voir la liste des utilisateurs
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_USERS->value);
    }

    /**
     * Vérifie si l'utilisateur peut voir un utilisateur spécifique
     */
    public function view(User $user, User $target): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        // L'utilisateur peut voir son propre profil
        if ($user->id === $target->id) {
            return true;
        }

        // L'utilisateur peut voir les utilisateurs de son entreprise
        if ($user->company_id === $target->company_id) {
            return $user->hasPermission(PermissionEnum::VIEW_USERS->value);
        }

        return false;
    }

    /**
     * Vérifie si l'utilisateur peut créer un utilisateur
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::CREATE_USER->value);
    }

    /**
     * Vérifie si l'utilisateur peut mettre à jour un utilisateur
     */
    public function update(User $user, User $target): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        // L'utilisateur peut modifier son propre profil
        if ($user->id === $target->id) {
            return true;
        }

        // L'utilisateur peut modifier les utilisateurs de son entreprise
        if ($user->company_id === $target->company_id) {
            return $user->hasPermission(PermissionEnum::UPDATE_USER->value);
        }

        return false;
    }

    /**
     * Vérifie si l'utilisateur peut supprimer un utilisateur
     */
    public function delete(User $user, User $target): bool
    {
        // Empêcher la suppression de son propre compte
        if ($user->id === $target->id) {
            return false;
        }

        if ($user->role?->name === 'super_admin') {
            return true;
        }

        if ($user->company_id === $target->company_id) {
            return $user->hasPermission(PermissionEnum::DELETE_USER->value);
        }

        return false;
    }

    /**
     * Vérifie si l'utilisateur peut bloquer un utilisateur
     */
    public function block(User $user, User $target): bool
    {
        // Empêcher le blocage de son propre compte
        if ($user->id === $target->id) {
            return false;
        }

        if ($user->role?->name === 'super_admin') {
            return true;
        }

        if ($user->company_id === $target->company_id) {
            return $user->hasPermission(PermissionEnum::UPDATE_USER->value);
        }

        return false;
    }

    /**
     * Vérifie si l'utilisateur peut débloquer un utilisateur
     */
    public function unblock(User $user, User $target): bool
    {
        return $this->block($user, $target);
    }
}