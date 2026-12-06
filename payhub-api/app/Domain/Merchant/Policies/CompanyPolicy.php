<?php

namespace App\Domain\Merchant\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\PermissionEnum;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Auth\Access\HandlesAuthorization;

class CompanyPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        if ($user->company_id === null) {
            return $user->hasPermission(PermissionEnum::VIEW_COMPANIES->value);
        }

        return $user->memberships()->exists() || $user->hasPermission(PermissionEnum::VIEW_COMPANIES->value);
    }

    public function view(User $user, Company $company): bool
    {
        // Voir sa propre fiche entreprise est permis ; jamais celle d'un autre tenant,
        // même avec la permission globale view_companies.
        return $user->belongsToCompany($company->id);
    }

    public function create(User $user): bool
    {
        return $this->isPlatformContext($user)
            && $user->hasPermission(PermissionEnum::CREATE_COMPANY->value);
    }

    public function update(User $user, Company $company): bool
    {
        return $user->belongsToCompany($company->id)
            && $user->hasPermission(PermissionEnum::UPDATE_COMPANY->value);
    }

    public function delete(User $user, Company $company): bool
    {
        return $this->isPlatformContext($user)
            && $user->hasPermission(PermissionEnum::DELETE_COMPANY->value);
    }

    public function restore(User $user, Company $company): bool
    {
        return $this->delete($user, $company);
    }

    public function suspend(User $user, Company $company): bool
    {
        return $this->isPlatformContext($user)
            && $user->hasPermission(PermissionEnum::SUSPEND_COMPANY->value);
    }

    public function activate(User $user, Company $company): bool
    {
        return $this->isPlatformContext($user)
            && $user->hasPermission(PermissionEnum::UPDATE_COMPANY->value);
    }

    public function reactivate(User $user, Company $company): bool
    {
        return $this->activate($user, $company);
    }

    private function isPlatformContext(User $user): bool
    {
        return $user->company_id === null && ! app(TenantContext::class)->hasTenant();
    }
}
