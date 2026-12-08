<?php

namespace App\Domain\Payout\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Payout\Models\Payout;
use App\Shared\Enums\PermissionEnum;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class PayoutPolicy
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

    public function view(User $user, Payout $payout): bool
    {
        return $user->belongsToCompany($payout->company_id)
            && $user->hasPermission(PermissionEnum::VIEW_PAYMENTS->value);
    }

    public function create(User $user): bool
    {
        return app(TenantContext::class)->hasTenant()
            && $user->hasPermission(PermissionEnum::CREATE_PAYMENT->value);
    }

    public function process(User $user, Payout $payout): bool
    {
        return $user->belongsToCompany($payout->company_id)
            && $user->hasPermission(PermissionEnum::CREATE_PAYMENT->value);
    }

    public function cancel(User $user, Payout $payout): bool
    {
        return $payout->canBeCancelled()
            && $user->belongsToCompany($payout->company_id)
            && $user->hasPermission(PermissionEnum::CANCEL_PAYMENT->value);
    }
}
