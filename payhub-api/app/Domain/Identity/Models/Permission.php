<?php

/**
 * Modèle représentant une permission dans le système
 * Une permission est une action autorisée sur une ressource
 */
namespace App\Domain\Identity\Models;

use App\Shared\Enums\PermissionEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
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
     * Relation : Une permission peut être assignée à plusieurs rôles
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions');
    }

    /**
     * Vérifie si la permission est un enum valide
     */
    public function isValidEnum(): bool
    {
        try {
            PermissionEnum::from($this->name);
            return true;
        } catch (\ValueError $e) {
            return false;
        }
    }

    /**
     * Retourne le libellé de la permission depuis l'enum
     */
    public function getLabelAttribute(): string
    {
        try {
            return PermissionEnum::from($this->name)->label();
        } catch (\ValueError $e) {
            return $this->name;
        }
    }

    /**
     * Retourne le groupe de la permission depuis l'enum
     */
    public function getGroupAttribute(): string
    {
        try {
            return PermissionEnum::from($this->name)->group();
        } catch (\ValueError $e) {
            return 'Autre';
        }
    }

    /**
     * Scope : Filtrer par groupe
     */
    public function scopeByGroup($query, string $group)
    {
        $permissions = array_filter(
            PermissionEnum::cases(),
            fn($p) => $p->group() === $group
        );
        
        $names = array_map(fn($p) => $p->value, $permissions);
        
        return $query->whereIn('name', $names);
    }
}