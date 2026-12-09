<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Gestion des clés API réservée aux utilisateurs authentifiés (Sanctum) du tenant.
 * Une clé API ne peut jamais créer, lister, faire tourner ou révoquer des clés API
 * (refusée en amont par AuthServiceProvider::authorizeApiKey).
 */
class ApiKeyPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('view_api_keys');
    }

    public function view(User $user, ApiKey $apiKey): bool
    {
        return $user->belongsToCompany($apiKey->company_id)
            && $user->hasPermission('view_api_keys');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('create_api_key');
    }

    public function rotate(User $user, ApiKey $apiKey): bool
    {
        return $user->belongsToCompany($apiKey->company_id)
            && $user->hasPermission('rotate_api_key');
    }

    public function revoke(User $user, ApiKey $apiKey): bool
    {
        return $user->belongsToCompany($apiKey->company_id)
            && $user->hasPermission('revoke_api_key');
    }

    public function delete(User $user, ApiKey $apiKey): bool
    {
        return $this->revoke($user, $apiKey);
    }
}
