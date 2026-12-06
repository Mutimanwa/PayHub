<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Identity\Models\User;
use App\Shared\Enums\PermissionEnum;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class UserPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_USERS->value);
    }

    public function view(User $user, User $target): bool
    {
        if ($user->id === $target->id) {
            return true;
        }

        return $this->sharesCurrentTenant($target)
            && $user->hasPermission(PermissionEnum::VIEW_USERS->value);
    }

    public function create(User $user): bool
    {
        return app(TenantContext::class)->hasTenant()
            && $user->hasPermission(PermissionEnum::CREATE_USER->value);
    }

    public function update(User $user, User $target): bool
    {
        if ($user->id === $target->id) {
            return true;
        }

        return $this->sharesCurrentTenant($target)
            && $user->hasPermission(PermissionEnum::UPDATE_USER->value);
    }

    public function delete(User $user, User $target): bool
    {
        if ($user->id === $target->id) {
            return false;
        }

        return $this->sharesCurrentTenant($target)
            && $user->hasPermission(PermissionEnum::DELETE_USER->value);
    }

    public function block(User $user, User $target): bool
    {
        if ($user->id === $target->id) {
            return false;
        }

        return $this->sharesCurrentTenant($target)
            && $user->hasPermission(PermissionEnum::UPDATE_USER->value);
    }

    public function unblock(User $user, User $target): bool
    {
        return $this->block($user, $target);
    }

    private function sharesCurrentTenant(User $target): bool
    {
        $tenantId = app(TenantContext::class)->companyId();

        return $tenantId !== null && $target->belongsToCompany($tenantId);
    }
}
