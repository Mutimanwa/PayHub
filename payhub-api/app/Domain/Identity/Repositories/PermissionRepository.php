<?php

/**
 * Repository pour les permissions
 */

namespace App\Domain\Identity\Repositories;

use App\Domain\Identity\Models\Permission;
use Illuminate\Support\Collection;

class PermissionRepository
{
    public function all(): Collection
    {
        return Permission::orderBy('name')->get();
    }

    public function findById(int $id): ?Permission
    {
        return Permission::find($id);
    }

    public function findByName(string $name): ?Permission
    {
        return Permission::where('name', $name)->first();
    }

    public function create(array $data): Permission
    {
        return Permission::create($data);
    }

    public function delete(Permission $permission): bool
    {
        return (bool) $permission->delete();
    }

    public function nameExists(string $name, ?int $excludePermissionId = null): bool
    {
        return Permission::where('name', $name)
            ->when($excludePermissionId, fn ($query) => $query->where('id', '!=', $excludePermissionId))
            ->exists();
    }
}
