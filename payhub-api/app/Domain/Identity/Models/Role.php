<?php

/**
 * Modèle représentant un rôle dans le système
 * Un rôle est un ensemble de permissions assigné à un utilisateur
 */

namespace App\Domain\Identity\Models;

use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    use HasFactory;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'name',
        'description',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'pivot',
    ];

    /**
     * Relation : Un rôle peut avoir plusieurs permissions
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }

    /**
     * Relation : Un rôle peut être assigné à plusieurs utilisateurs
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_users');
    }

    /**
     * Vérifie si le rôle possède une permission spécifique
     */
    public function hasPermission(string $permissionName): bool
    {
        return $this->permissions()->where('name', $permissionName)->exists();
    }

    /**
     * Vérifie si le rôle possède l'une des permissions données
     */
    public function hasAnyPermission(array $permissionNames): bool
    {
        return $this->permissions()->whereIn('name', $permissionNames)->exists();
    }

    /**
     * Vérifie si le rôle possède toutes les permissions données
     */
    public function hasAllPermissions(array $permissionNames): bool
    {
        $count = $this->permissions()->whereIn('name', $permissionNames)->count();

        return $count === count($permissionNames);
    }

    /**
     * Scope : Filtrer les rôles actifs
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope : Rechercher un rôle par son nom
     */
    public function scopeByName($query, string $name)
    {
        return $query->where('name', $name);
    }

    /**
     * Résout la factory associée (modèles hors App\Models).
     */
    protected static function newFactory(): RoleFactory
    {
        return RoleFactory::new();
    }
}
