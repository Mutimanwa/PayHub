<?php

namespace App\Domain\Payout\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Payout\Models\Payout;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;

class PayoutPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $this->isAdmin($user) || $user->hasPermission(PermissionEnum::VIEW_REPORTS->value);
    }

    public function view(User $user, Payout $payout): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->company_id === $payout->company_id;
    }

    public function create(User $user): bool
    {
        return in_array($user->role?->name, ['super_admin', 'admin'], true);
    }

    public function process(User $user, Payout $payout): bool
    {
        if (! $this->isAdmin($user)) {
            return false;
        }

        return $user->role?->name === 'super_admin' || $user->company_id === $payout->company_id;
    }

    public function cancel(User $user, Payout $payout): bool
    {
        if (! $payout->canBeCancelled()) {
            return false;
        }

        return $this->process($user, $payout);
    }

    private function isAdmin(User $user): bool
    {
        return in_array($user->role?->name, ['super_admin', 'admin'], true);
    }
}
