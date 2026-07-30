<?php

namespace App\Domain\Fraud\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Fraud\Models\FraudRule;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;

class FraudPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, FraudRule $rule): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->company_id === $rule->company_id;
    }

    public function create(User $user): bool
    {
        return in_array($user->role?->name, ['super_admin', 'admin']);
    }

    public function update(User $user, FraudRule $rule): bool
    {
        if ($user->company_id !== $rule->company_id) {
            return false;
        }

        return in_array($user->role?->name, ['super_admin', 'admin']);
    }

    public function delete(User $user, FraudRule $rule): bool
    {
        if ($user->company_id !== $rule->company_id) {
            return false;
        }

        return in_array($user->role?->name, ['super_admin', 'admin']);
    }

    public function review(User $user, FraudRule $rule): bool
    {
        if ($user->company_id !== $rule->company_id) {
            return false;
        }

        return in_array($user->role?->name, ['super_admin', 'admin', 'manager']);
    }
}