<?php

namespace App\Domain\Subscription\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Subscription\Models\Subscription;
use Illuminate\Auth\Access\HandlesAuthorization;

class SubscriptionPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Subscription $subscription): bool
    {

        return $user->belongsToCompany($subscription->company_id);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Subscription $subscription): bool
    {
        if (! $user->belongsToCompany($subscription->company_id)) {
            return false;
        }

        return true;
    }

    public function cancel(User $user, Subscription $subscription): bool
    {
        if (! $user->belongsToCompany($subscription->company_id)) {
            return false;
        }

        return true;
    }
}
