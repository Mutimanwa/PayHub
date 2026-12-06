<?php

/**
 * Modèle de liaison entre les entreprises et les utilisateurs
 * Permet d'assigner un rôle spécifique à un utilisateur dans une entreprise
 */

namespace App\Domain\Merchant\Models;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Shared\Enums\CompanyUserRole;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyUser extends Model
{
    use BelongsToCompany;

    /**
     * Indique si le modèle a des timestamps
     */
    public $timestamps = false;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'user_id',
        'role_id',
        'joined_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'created_at' => 'datetime',
        'joined_at' => 'datetime',
    ];

    /**
     * Relation : La liaison appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : La liaison appartient à un utilisateur
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relation : La liaison a un rôle
     *
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * Vérifie si l'utilisateur est un administrateur de l'entreprise
     */
    public function isCompanyAdmin(): bool
    {
        $role = CompanyUserRole::tryFrom($this->role->name ?? '');

        return $role?->isAdmin() ?? false;
    }

    /**
     * Vérifie si l'utilisateur a la priorité donnée
     */
    public function hasPriority(int $minimumPriority): bool
    {
        $role = CompanyUserRole::tryFrom($this->role->name ?? '');

        return $role !== null && $role->priority() >= $minimumPriority;
    }
}
