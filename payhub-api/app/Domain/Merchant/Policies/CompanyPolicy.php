<?php

namespace App\Domain\Merchant\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;

class CompanyPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_COMPANIES->value);
    }

    public function view(User $user, Company $company): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        if ($user->company_id === $company->id) {
            return true;
        }

        return $user->hasPermission(PermissionEnum::VIEW_COMPANIES->value);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::CREATE_COMPANY->value);
    }

    public function update(User $user, Company $company): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        if ($user->company_id === $company->id) {
            return $user->hasPermission(PermissionEnum::UPDATE_COMPANY->value);
        }

        return false;
    }

    public function delete(User $user, Company $company): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->hasPermission(PermissionEnum::DELETE_COMPANY->value);
    }

    public function suspend(User $user, Company $company): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->hasPermission(PermissionEnum::SUSPEND_COMPANY->value);
    }

    public function activate(User $user, Company $company): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->hasPermission(PermissionEnum::UPDATE_COMPANY->value);
    }
}
