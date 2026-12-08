<?php

namespace App\Domain\Provider\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\PermissionEnum;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class ProviderPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_PROVIDERS->value);
    }

    public function view(User $user, Provider $provider): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_PROVIDERS->value);
    }

    public function create(User $user): bool
    {
        return $this->isPlatformContext($user)
            && $user->hasPermission(PermissionEnum::CREATE_PROVIDER->value);
    }

    public function update(User $user, Provider $provider): bool
    {
        return $this->isPlatformContext($user)
            && $user->hasPermission(PermissionEnum::UPDATE_PROVIDER->value);
    }

    public function delete(User $user, Provider $provider): bool
    {
        return $this->isPlatformContext($user)
            && $user->hasPermission(PermissionEnum::DELETE_PROVIDER->value);
    }

    public function configure(User $user, Provider $provider): bool
    {
        return app(TenantContext::class)->hasTenant()
            && $user->hasPermission(PermissionEnum::CONFIGURE_PROVIDER->value);
    }

    private function isPlatformContext(User $user): bool
    {
        return $user->company_id === null && ! app(TenantContext::class)->hasTenant();
    }
}
