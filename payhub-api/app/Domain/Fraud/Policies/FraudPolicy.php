<?php

namespace App\Domain\Fraud\Policies;

use App\Domain\Fraud\Models\FraudRule;
use App\Domain\Identity\Models\User;
use App\Shared\Enums\PermissionEnum;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class FraudPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return app(TenantContext::class)->hasTenant()
            && $user->hasPermission(PermissionEnum::VIEW_PAYMENTS->value);
    }

    public function view(User $user, FraudRule $rule): bool
    {
        return $user->belongsToCompany($rule->company_id)
            && $user->hasPermission(PermissionEnum::VIEW_PAYMENTS->value);
    }

    public function create(User $user): bool
    {
        return app(TenantContext::class)->hasTenant()
            && $user->hasPermission(PermissionEnum::CONFIGURE_PROVIDER->value);
    }

    public function update(User $user, FraudRule $rule): bool
    {
        return $user->belongsToCompany($rule->company_id)
            && $user->hasPermission(PermissionEnum::CONFIGURE_PROVIDER->value);
    }

    public function delete(User $user, FraudRule $rule): bool
    {
        return $this->update($user, $rule);
    }

    public function review(User $user, FraudRule $rule): bool
    {
        return $user->belongsToCompany($rule->company_id)
            && $user->hasPermission(PermissionEnum::VIEW_PAYMENTS->value);
    }
}
