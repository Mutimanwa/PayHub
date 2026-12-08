<?php

namespace App\Domain\Payment\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;

class PaymentPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_PAYMENTS->value);
    }

    public function view(User $user, Payment $payment): bool
    {

        if ($user->belongsToCompany($payment->company_id)) {
            return $user->hasPermission(PermissionEnum::VIEW_PAYMENTS->value);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::CREATE_PAYMENT->value);
    }

    public function cancel(User $user, Payment $payment): bool
    {
        if (! $user->belongsToCompany($payment->company_id)) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::CANCEL_PAYMENT->value);
    }

    public function refund(User $user, Payment $payment): bool
    {
        if (! $user->belongsToCompany($payment->company_id)) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::REFUND_PAYMENT->value);
    }

    public function export(User $user, Payment $payment): bool
    {
        if (! $user->belongsToCompany($payment->company_id)) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::EXPORT_PAYMENTS->value);
    }
}
