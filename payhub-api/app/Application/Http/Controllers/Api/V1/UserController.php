<?php

/**
 * Contrôleur de gestion des utilisateurs d'une entreprise
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Resources\UserResource;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\UserRepository;
use App\Domain\Identity\Services\AuthService;
use App\Shared\Enums\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly AuthService $authService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $this->authorize('viewAny', User::class);

        $companyId = $actor instanceof User
            ? ($actor->role?->name === 'super_admin'
                ? (int) $request->input('company_id', $actor->company_id ?? 0)
                : (int) $actor->company_id)
            : (int) $request->input('company_id', 0);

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
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
        ]);

        $actor = $request->user();
        $validated['company_id'] = $actor instanceof User ? $actor->company_id : null;

        $user = $this->authService->register($validated);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur créé avec succès.',
            'data' => new UserResource($user->load('role')),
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
            'role_id' => ['sometimes', 'nullable', 'integer', 'exists:roles,id'],
        ]);

        if (isset($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        }

        // Seul un super_admin plateforme peut modifier le rôle ou le statut via cet endpoint.
        $actor = $request->user();
        if (! ($actor instanceof User && $actor->role?->name === 'super_admin') && $actor?->id !== $user->id) {
            unset($validated['role_id']);
        }
        if ($actor?->id === $user->id) {
            unset($validated['role_id']);
        }

        $user = $this->userRepository->update($user, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur mis à jour avec succès.',
            'data' => new UserResource($user->load('role')),
        ]);
    }

    public function destroy(User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        $this->userRepository->delete($user);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur supprimé avec succès.',
        ]);
    }

    public function block(User $user): JsonResponse
    {
        $this->authorize('block', $user);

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

        $user = $this->userRepository->update($user, ['status' => UserStatus::ACTIVE->value]);

        return response()->json([
            'success' => true,
            'message' => 'Utilisateur débloqué avec succès.',
            'data' => new UserResource($user),
        ]);
    }
}
