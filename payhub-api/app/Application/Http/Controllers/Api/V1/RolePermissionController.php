<?php

/**
 * Contrôleur de gestion des rôles et permissions
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\RolePermission\AssignPermissionRequest;
use App\Application\Http\Requests\RolePermission\CreatePermissionRequest;
use App\Application\Http\Requests\RolePermission\CreateRoleRequest;
use App\Application\Http\Resources\PermissionResource;
use App\Application\Http\Resources\RoleResource;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\PermissionRepository;
use App\Domain\Identity\Repositories\RoleRepository;
use App\Domain\Identity\Services\RolePermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RolePermissionController extends Controller
{
    public function __construct(
        private readonly RolePermissionService $rolePermissionService,
        private readonly RoleRepository $roleRepository,
        private readonly PermissionRepository $permissionRepository
    ) {}

    // ==================== Rôles ====================

    /**
     * Liste tous les rôles
     */
    public function indexRoles(): JsonResponse
    {
        $roles = $this->roleRepository->allWithPermissions();
        $actor = request()->user();
        if (! ($actor instanceof User && $actor->isPlatformAdmin())) {
            $roles = $roles->reject(fn ($role) => $role->name === 'super_admin')->values();
        }

        return response()->json([
            'success' => true,
            'data' => RoleResource::collection($roles),
        ]);
    }

    /**
     * Crée un nouveau rôle
     */
    public function createRole(CreateRoleRequest $request): JsonResponse
    {
        $role = $this->rolePermissionService->createRole($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Rôle créé avec succès.',
            'data' => new RoleResource($role),
        ], 201);
    }

    /**
     * Affiche les détails d'un rôle
     */
    public function showRole(int $roleId): JsonResponse
    {
        $role = $this->roleRepository->findById($roleId);
        $actor = request()->user();
        if ($role && $role->name === 'super_admin' && ! ($actor instanceof User && $actor->isPlatformAdmin())) {
            $role = null;
        }

        if (! $role) {
            return response()->json([
                'success' => false,
                'message' => 'Rôle non trouvé.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new RoleResource($role->load('permissions')),
        ]);
    }

    /**
     * Met à jour un rôle
     */
    public function updateRole(CreateRoleRequest $request, int $roleId): JsonResponse
    {
        $role = $this->roleRepository->findById($roleId);

        if (! $role) {
            return response()->json([
                'success' => false,
                'message' => 'Rôle non trouvé.',
            ], 404);
        }

        $role = $this->roleRepository->update($role, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Rôle mis à jour avec succès.',
            'data' => new RoleResource($role),
        ]);
    }

    /**
     * Supprime un rôle
     */
    public function deleteRole(int $roleId): JsonResponse
    {
        $role = $this->roleRepository->findById($roleId);

        if (! $role) {
            return response()->json([
                'success' => false,
                'message' => 'Rôle non trouvé.',
            ], 404);
        }

        $this->roleRepository->delete($role);

        return response()->json([
            'success' => true,
            'message' => 'Rôle supprimé avec succès.',
        ]);
    }

    // ==================== Permissions ====================

    /**
     * Liste toutes les permissions
     */
    public function indexPermissions(): JsonResponse
    {
        $permissions = $this->permissionRepository->all();

        return response()->json([
            'success' => true,
            'data' => PermissionResource::collection($permissions),
        ]);
    }

    /**
     * Crée une nouvelle permission
     */
    public function createPermission(CreatePermissionRequest $request): JsonResponse
    {
        $permission = $this->rolePermissionService->createPermission($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Permission créée avec succès.',
            'data' => new PermissionResource($permission),
        ], 201);
    }

    /**
     * Affiche les détails d'une permission
     */
    public function showPermission(int $permissionId): JsonResponse
    {
        $permission = $this->permissionRepository->findById($permissionId);

        if (! $permission) {
            return response()->json([
                'success' => false,
                'message' => 'Permission non trouvée.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new PermissionResource($permission),
        ]);
    }

    /**
     * Supprime une permission
     */
    public function deletePermission(int $permissionId): JsonResponse
    {
        $permission = $this->permissionRepository->findById($permissionId);

        if (! $permission) {
            return response()->json([
                'success' => false,
                'message' => 'Permission non trouvée.',
            ], 404);
        }

        $this->permissionRepository->delete($permission);

        return response()->json([
            'success' => true,
            'message' => 'Permission supprimée avec succès.',
        ]);
    }

    // ==================== Assignation ====================

    /**
     * Assigne une permission à un rôle
     */
    public function assignPermission(AssignPermissionRequest $request): JsonResponse
    {
        $this->rolePermissionService->assignPermissionToRole(
            $request->input('role_id'),
            $request->input('permission_id')
        );

        return response()->json([
            'success' => true,
            'message' => 'Permission assignée au rôle avec succès.',
        ]);
    }

    /**
     * Retire une permission d'un rôle
     */
    public function revokePermission(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'permission_id' => ['required', 'integer', 'exists:permissions,id'],
        ]);

        $role = $this->roleRepository->findById($validated['role_id']);
        $role->permissions()->detach($validated['permission_id']);

        return response()->json([
            'success' => true,
            'message' => 'Permission retirée du rôle avec succès.',
        ]);
    }

    /**
     * Synchronise les permissions d'un rôle
     */
    public function syncPermissions(Request $request, int $roleId): JsonResponse
    {
        $validated = $request->validate([
            'permission_ids' => ['required', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role = $this->roleRepository->findById($roleId);

        if (! $role) {
            return response()->json([
                'success' => false,
                'message' => 'Rôle non trouvé.',
            ], 404);
        }

        $this->rolePermissionService->syncPermissions($roleId, $validated['permission_ids']);

        return response()->json([
            'success' => true,
            'message' => 'Permissions synchronisées avec succès.',
        ]);
    }
}
