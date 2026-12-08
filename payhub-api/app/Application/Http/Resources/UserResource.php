<?php

/**
 * Resource pour l'utilisateur
 */

namespace App\Application\Http\Resources;

use App\Domain\Identity\Models\User;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tenant = app(TenantContext::class);
        $effectiveRole = $this->isPlatformAdmin()
            ? $this->role
            : ($tenant->hasTenant() ? $this->roleInCompany($tenant->companyId()) : null);

        $tenantCompany = $tenant->company();
        $company = $tenantCompany ?? ($this->relationLoaded('company') ? $this->company : null);

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'role' => $effectiveRole ? [
                'id' => $effectiveRole->id,
                'name' => $effectiveRole->name,
            ] : null,
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
            ] : null,
            'two_factor_enabled' => $this->two_factor_enabled,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
