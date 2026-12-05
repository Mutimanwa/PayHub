<?php

/**
 * Modèle représentant un utilisateur du système
 * L'utilisateur peut appartenir à une entreprise et avoir un rôle
 */

namespace App\Domain\Identity\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\UserStatus;
use App\Shared\Traits\HasUuid;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasUuid, Notifiable, SoftDeletes;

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
     * Vérifie si l'utilisateur a une permission spécifique
     */
    public function hasPermission(string $permissionName): bool
    {
        if (! $this->role) {
            return false;
        }

        return $this->role->hasPermission($permissionName);
    }

    /**
     * Vérifie si l'utilisateur a l'une des permissions données
     */
    public function hasAnyPermission(array $permissionNames): bool
    {
        if (! $this->role) {
            return false;
        }

        return $this->role->hasAnyPermission($permissionNames);
    }

    /**
     * Vérifie si l'utilisateur a toutes les permissions données
     */
    public function hasAllPermissions(array $permissionNames): bool
    {
        if (! $this->role) {
            return false;
        }

        return $this->role->hasAllPermissions($permissionNames);
    }

    /**
     * Retourne toutes les permissions de l'utilisateur via son rôle
     */
    public function getPermissionsAttribute()
    {
        return $this->role->permissions ?? collect();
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
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
