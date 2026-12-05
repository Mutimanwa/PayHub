<?php

namespace App\Domain\Refund\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Refund\Models\Refund;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;

class RefundPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_PAYMENTS->value);
    }

    public function view(User $user, Refund $refund): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        if ($user->company_id === $refund->payment->company_id) {
            return $user->hasPermission(PermissionEnum::VIEW_PAYMENTS->value);
        }

        return false;
    }

    public function create(User $user, Refund $refund): bool
    {
        if ($user->company_id !== $refund->payment->company_id) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::REFUND_PAYMENT->value);
    }

    public function process(User $user, Refund $refund): bool
    {
        if ($user->company_id !== $refund->payment->company_id) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::REFUND_PAYMENT->value);
    }

    public function cancel(User $user, Refund $refund): bool
    {
        if ($user->company_id !== $refund->payment->company_id) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::REFUND_PAYMENT->value);
    }
}
