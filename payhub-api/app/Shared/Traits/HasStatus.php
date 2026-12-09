<?php

/**
 * Trait pour gérer les statuts
 */

namespace App\Shared\Traits;

trait HasStatus
{
    /**
     * Vérifie si l'entité est active
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Vérifie si l'entité est inactive
     */
    public function isInactive(): bool
    {
        return $this->status === 'inactive';
    }

    /**
     * Active l'entité
     */
    public function activate(): void
    {
        $this->update(['status' => 'active']);
    }

    /**
     * Désactive l'entité
     */
    public function deactivate(): void
    {
        $this->update(['status' => 'inactive']);
    }

    /**
     * Suspend l'entité
     */
    public function suspend(): void
    {
        $this->update(['status' => 'suspended']);
    }

    /**
     * Scope : Filtrer les entités actives
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope : Filtrer les entités inactives
     */
    public function scopeInactive($query)
    {
        return $query->where('status', 'inactive');
    }

    /**
     * Scope : Filtrer les entités suspendues
     */
    public function scopeSuspended($query)
    {
        return $query->where('status', 'suspended');
    }
}
