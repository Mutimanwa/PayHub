<?php

namespace App\Domain\Wallet\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Wallet\Models\Wallet;
use App\Shared\Enums\PermissionEnum;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class WalletPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return app(TenantContext::class)->hasTenant();
    }

    public function view(User $user, Wallet $wallet): bool
    {

        return $user->belongsToCompany($wallet->company_id);
    }

    public function create(User $user): bool
    {
        // Seul le super admin ou l'admin peuvent créer des wallets
        return $user->hasPermission(PermissionEnum::CREATE_PAYMENT->value);
    }

    public function update(User $user, Wallet $wallet): bool
    {
        if (! $user->belongsToCompany($wallet->company_id)) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::CREATE_PAYMENT->value);
    }

    public function freeze(User $user, Wallet $wallet): bool
    {
        if (! $user->belongsToCompany($wallet->company_id)) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::CREATE_PAYMENT->value);
    }

    public function unfreeze(User $user, Wallet $wallet): bool
    {
        return $this->freeze($user, $wallet);
    }
}
