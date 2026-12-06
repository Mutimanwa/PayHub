<?php

/**
 * Contrôleur de gestion des utilisateurs d'une entreprise
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Resources\UserResource;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\UserRepository;
use App\Domain\Identity\Services\AuthService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Shared\Enums\CompanyUserRole;
use App\Shared\Enums\UserStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly AuthService $authService,
        private readonly TenantContext $tenantContext
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $companyId = $this->tenantContext->companyId() ?? $request->integer('company_id');
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $users = $companyId > 0
            ? $this->userRepository->paginateForCompany($companyId, $perPage)
            : User::with('role')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => UserResource::collection($users),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', User::class);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:50'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
        ]);

        $companyId = $this->tenantContext->companyId() ?? $request->integer('company_id');
        $company = Company::withoutTenancy()->findOrFail($companyId);

        /** @var Role $role */
        $role = Role::findOrFail($validated['role_id']);
        $actor = $request->user();
        if ($actor instanceof User && ! $actor->isPlatformAdmin()) {
            $this->assertRoleWithinActorPriority($actor, $role);
        }

        $user = $this->authService->createCompanyMember($company, $validated, $role);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur créé avec succès.',
            'data' => new UserResource($user),
        ], 201);
    }

    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return response()->json([
            'success' => true,
            'data' => new UserResource($user->load(['role', 'company'])),
        ]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => ['sometimes', 'string', 'min:8'],
            'role_id' => ['sometimes', 'integer', 'exists:roles,id'],
        ]);

        $actor = $request->user();
        $newRoleId = $validated['role_id'] ?? null;
        unset($validated['role_id']);

        if (isset($validated['password'])) {
            // Un gestionnaire ne réinitialise pas le mot de passe d'un tiers via cette route.
            if (! $actor instanceof User || $actor->id !== $user->id) {
                unset($validated['password']);
            } else {
                $validated['password'] = Hash::make($validated['password']);
            }
        }

        if ($newRoleId !== null) {
            if (! $actor instanceof User) {
                throw ValidationException::withMessages(['role_id' => ['Action réservée à un utilisateur Sanctum.']]);
            }

            /** @var Role $newRole */
            $newRole = Role::findOrFail($newRoleId);
            $this->authService->assertAssignableCompanyRole($newRole);

            if ($actor->isPlatformAdmin()) {
                // Le super_admin plateforme modifie le rôle global uniquement pour un compte plateforme.
                if ($user->company_id === null) {
                    $validated['role_id'] = $newRole->id;
                }
            } else {
                if ($actor->id === $user->id) {
                    throw ValidationException::withMessages(['role_id' => ['Vous ne pouvez pas modifier votre propre rôle.']]);
                }

                $tenantId = $this->tenantContext->companyId();
                $this->assertRoleWithinActorPriority($actor, $newRole);

                $targetMembership = $user->membershipInCompany($tenantId);
                if ($targetMembership?->role) {
                    $this->assertRoleWithinActorPriority($actor, $targetMembership->role);
                }

                CompanyUser::withoutTenancy()->updateOrCreate(
                    ['company_id' => $tenantId, 'user_id' => $user->id],
                    ['role_id' => $newRole->id, 'joined_at' => $targetMembership->joined_at ?? now()]
                );
            }
        }

        if ($validated !== []) {
            $user = $this->userRepository->update($user, $validated);
        }

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur mis à jour avec succès.',
            'data' => new UserResource($user->fresh(['role', 'company'])),
        ]);
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);
        $this->assertCanManageTarget($user);

        $this->userRepository->delete($user);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur supprimé avec succès.',
        ]);
    }

    public function block(User $user): JsonResponse
    {
        $this->authorize('block', $user);
        $this->assertCanManageTarget($user);

        $user = $this->userRepository->update($user, ['status' => UserStatus::BLOCKED->value]);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur bloqué avec succès.',
            'data' => new UserResource($user),
        ]);
    }

    public function unblock(User $user): JsonResponse
    {
        $this->authorize('unblock', $user);
        $this->assertCanManageTarget($user);

        $user = $this->userRepository->update($user, ['status' => UserStatus::ACTIVE->value]);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur débloqué avec succès.',
            'data' => new UserResource($user),
        ]);
    }

    private function assertCanManageTarget(User $target): void
    {
        $actor = request()->user();

        if (! $actor instanceof User || $actor->isPlatformAdmin()) {
            return;
        }

        $targetRole = $target->roleInCompany($this->tenantContext->companyId());
        if ($targetRole) {
            $this->assertRoleWithinActorPriority($actor, $targetRole);
        }
    }

    /**
     * Un gestionnaire ne peut ni attribuer ni modifier un rôle de priorité supérieure à la sienne.
     */
    private function assertRoleWithinActorPriority(User $actor, Role $role): void
    {
        $actorRoleName = $actor->roleInCompany($this->tenantContext->companyId())->name ?? '';
        $actorPriority = CompanyUserRole::tryFrom($actorRoleName)?->priority() ?? 0;
        $targetPriority = CompanyUserRole::tryFrom($role->name)?->priority() ?? 0;

        if ($targetPriority > $actorPriority) {
            throw ValidationException::withMessages([
                'role_id' => ['Vous ne pouvez pas gérer ou attribuer un rôle supérieur au vôtre.'],
            ]);
        }
    }
}
