<?php

namespace App\Domain\Developer\Policies;

use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Identity\Models\User;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;

class DeveloperPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_API_KEYS->value);
    }

    public function view(User $user, DeveloperApp $app): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->company_id === $app->company_id
            && $user->hasPermission(PermissionEnum::VIEW_API_KEYS->value);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::CREATE_API_KEY->value);
    }

    public function update(User $user, DeveloperApp $app): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->company_id === $app->company_id
            && $user->hasPermission(PermissionEnum::CREATE_API_KEY->value);
    }

    public function delete(User $user, DeveloperApp $app): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->company_id === $app->company_id
            && $user->hasPermission(PermissionEnum::REVOKE_API_KEY->value);
    }
}
