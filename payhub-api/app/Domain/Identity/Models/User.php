<?php

/**
 * Modèle représentant un utilisateur du système
 * L'utilisateur peut appartenir à une entreprise et avoir un rôle
 */

namespace App\Domain\Identity\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Shared\Enums\UserStatus;
use App\Shared\Tenancy\BelongsToCompany;
use App\Shared\Tenancy\TenantContext;
use App\Shared\Traits\HasUuid;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use BelongsToCompany, HasApiTokens, HasFactory, HasUuid, Notifiable, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'uuid',
        'company_id',
        'role_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'password',
        'two_factor_enabled',
        'two_factor_secret',
        'email_verified_at',
        'phone_verified_at',
        'remember_token',
        'preferences',
        'status',
        'last_login_at',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'two_factor_enabled' => 'boolean',
        'preferences' => 'array',
        'password' => 'hashed',
    ];

    /**
     * Relation : Un utilisateur appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : Un utilisateur a un rôle
     *
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Rattachements de l'utilisateur aux entreprises (rôle par entreprise).
     *
     * @return HasMany<CompanyUser, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    /**
     * Entreprises auxquelles l'utilisateur appartient via company_users.
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_users')
            ->withPivot(['role_id', 'joined_at']);
    }

    /**
     * Raccourci pour obtenir le nom complet
     */
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return UserStatus::tryFrom($this->status)?->label() ?? $this->status;
    }

    /**
     * Vérifie si l'utilisateur peut se connecter
     */
    public function canLogin(): bool
    {
        $status = UserStatus::tryFrom($this->status);

        return $status?->canLogin() ?? false;
    }

    /**
     * Un administrateur plateforme est strictement un compte global (sans company_id)
     * portant le rôle global super_admin. Un rôle dans company_users ne confère jamais ce statut.
     */
    public function isPlatformAdmin(): bool
    {
        return $this->company_id === null && $this->role?->name === 'super_admin';
    }

    /**
     * Rattachement de l'utilisateur à une entreprise donnée.
     */
    public function membershipInCompany(?int $companyId): ?CompanyUser
    {
        if ($companyId === null) {
            return null;
        }

        $tenant = app(TenantContext::class);
        $resolved = $tenant->membership();

        if ($resolved && (int) $resolved->company_id === $companyId && (int) $resolved->user_id === (int) $this->id) {
            return $resolved;
        }

        /** @var CompanyUser|null $membership */
        $membership = CompanyUser::withoutTenancy()
            ->with('role.permissions')
            ->where('user_id', $this->id)
            ->where('company_id', $companyId)
            ->first();

        return $membership;
    }

    /**
     * Rôle effectif de l'utilisateur dans une entreprise (jamais super_admin).
     */
    public function roleInCompany(?int $companyId): ?Role
    {
        $role = $this->membershipInCompany($companyId)?->role;

        if (! $role || $role->name === 'super_admin') {
            return null;
        }

        return $role;
    }

    /**
     * Vérifie l'appartenance effective à une entreprise dans le contexte courant.
     */
    public function belongsToCompany(?int $companyId): bool
    {
        // Un compte plateforme super_admin n'est jamais « membre » d'une entreprise marchande.
        if ($companyId === null || $this->isPlatformAdmin()) {
            return false;
        }

        if ($this->membershipInCompany($companyId) !== null) {
            return true;
        }

        return (int) $this->company_id === $companyId && $this->role?->name !== 'super_admin';
    }

    /**
     * Vérifie le rôle de l'utilisateur dans l'entreprise courante (ou admin plateforme).
     *
     * @param  list<string>  $roles
     */
    public function hasRoleInCurrentCompany(array $roles): bool
    {
        if ($this->isPlatformAdmin()) {
            return true;
        }

        $tenant = app(TenantContext::class);
        if (! $tenant->shouldScope()) {
            return false;
        }

        $roleName = $this->roleInCompany($tenant->companyId())?->name;

        return $roleName !== null && in_array($roleName, $roles, true);
    }

    /**
     * Vérifie une permission sur le rôle du tenant courant (company_users),
     * jamais sur un rôle global d'un compte marchand.
     */
    public function hasPermission(string $permissionName): bool
    {
        if ($this->isPlatformAdmin()) {
            return true;
        }

        $tenant = app(TenantContext::class);

        if (! $tenant->shouldScope()) {
            // Compte équipe plateforme (ex. admin) hors contexte marchand :
            // uniquement les permissions explicitement liées à son rôle global, sans bypass.
            return $this->company_id === null
                && $this->role?->name === 'admin'
                && ($this->role->hasPermission($permissionName) ?? false);
        }

        $companyId = $tenant->companyId();
        if (! $this->belongsToCompany($companyId)) {
            return false;
        }

        return $this->roleInCompany($companyId)?->hasPermission($permissionName) ?? false;
    }

    /**
     * @param  array<int, string>  $permissionNames
     */
    public function hasAnyPermission(array $permissionNames): bool
    {
        foreach ($permissionNames as $permissionName) {
            if ($this->hasPermission($permissionName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $permissionNames
     */
    public function hasAllPermissions(array $permissionNames): bool
    {
        foreach ($permissionNames as $permissionName) {
            if (! $this->hasPermission($permissionName)) {
                return false;
            }
        }

        return $permissionNames !== [];
    }

    /**
     * Permissions effectives dans le tenant courant.
     */
    public function getPermissionsAttribute()
    {
        $tenant = app(TenantContext::class);
        $role = $tenant->shouldScope() ? $this->roleInCompany($tenant->companyId()) : null;

        return $role->permissions ?? collect();
    }

    /**
     * Mise à jour de la date de dernière connexion
     */
    public function updateLastLogin(): void
    {
        $this->update(['last_login_at' => now()]);
    }

    /**
     * Scope : Filtrer les utilisateurs actifs
     */
    public function scopeActive($query)
    {
        return $query->where('status', UserStatus::ACTIVE->value);
    }

    /**
     * Scope : Filtrer par entreprise (via company_users, avec compatibilité users.company_id).
     */
    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where(function (Builder $q) use ($companyId): void {
            $q->whereHas('memberships', fn (Builder $m) => $m->withoutGlobalScopes()->where('company_id', $companyId))
                ->orWhere($this->qualifyColumn('company_id'), $companyId);
        });
    }

    public function usesDirectCompanyIdForTenancy(): bool
    {
        return false;
    }

    /**
     * @param  Builder<Model>  $query
     */
    public function applyTenantScope(Builder $query, int $companyId): void
    {
        $query->where(function (Builder $q) use ($companyId): void {
            $q->whereExists(function ($sub) use ($companyId): void {
                $sub->selectRaw('1')
                    ->from('company_users')
                    ->whereColumn('company_users.user_id', $this->qualifyColumn('id'))
                    ->where('company_users.company_id', $companyId);
            })->orWhere($this->qualifyColumn('company_id'), $companyId);
        });
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
