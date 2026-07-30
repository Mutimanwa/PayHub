<?php

/**
 * Repository pour les rôles
 * Gère l'accès aux données des rôles
 */
namespace App\Domain\Identity\Repositories;

use App\Domain\Identity\Models\Role;
use Illuminate\Support\Collection;

class RoleRepository
{
    /**
     * Crée un nouveau rôle
     */
    public function create(array $data): Role
    {
        return Role::create($data);
    }

    /**
     * Trouve un rôle par son ID
     */
    public function findById(int $id): ?Role
    {
        return Role::find($id);
    }

    /**
     * Trouve un rôle par son nom
     */
    public function findByName(string $name): ?Role
    {
        return Role::where('name', $name)->first();
    }

    /**
     * Liste tous les rôles
     */
    public function all(): Collection
    {
        return Role::all();
    }

    /**
     * Liste les rôles avec leurs permissions
     */
    public function allWithPermissions(): Collection
    {
        return Role::with('permissions')->get();
    }

    /**
     * Met à jour un rôle
     */
    public function update(Role $role, array $data): Role
    {
        $role->fill($data);
        $role->save();
        
        return $role;
    }

    /**
     * Supprime un rôle
     */
    public function delete(Role $role): bool
    {
        return $role->delete();
    }

    /**
     * Synchronise les permissions d'un rôle
     */
    public function syncPermissions(Role $role, array $permissionIds): void
    {
        $role->permissions()->sync($permissionIds);
    }

    /**
     * Vérifie si un nom de rôle existe déjà
     */
    public function nameExists(string $name, ?int $excludeRoleId = null): bool
    {
        $query = Role::where('name', $name);
        
        if ($excludeRoleId) {
            $query->where('id', '!=', $excludeRoleId);
        }
        
        return $query->exists();
    }
}