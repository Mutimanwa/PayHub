<?php

/**
 * Contrôleur de gestion des sessions d'authentification
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Auth\LoginRequest;
use App\Application\Http\Requests\Auth\RefreshTokenRequest;
use App\Application\Http\Resources\AuthResource;
use App\Application\Http\Resources\UserResource;
use App\Domain\Audit\Services\AuditService;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuthService;
use App\Domain\Identity\Services\TokenService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly TokenService $tokenService,
        private readonly AuditService $auditService
    ) {}

    /**
     * Connexion d'un utilisateur
     */
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            // Authentifier l'utilisateur
            $user = $this->authService->authenticate($request->only(['email', 'password']));

            // Fail-closed : ne jamais émettre de jeton si le 2FA est requis sans vérificateur TOTP réel.
            if ($user->two_factor_enabled) {
                throw ValidationException::withMessages([
                    'two_factor' => ['La vérification 2FA est temporairement indisponible. Contactez le support.'],
                ]);
            }

            // Créer les tokens
            $tokens = $this->tokenService->createToken(
                $user,
                $request->input('device_name', 'web')
            );

            // Journaliser l'audit
            $this->auditService->logLogin($user, $request);

            return response()->json([
                'success' => true,
                'message' => 'Connexion réussie.',
                'data' => new AuthResource($user, $tokens),
            ]);
        } catch (ValidationException $e) {
            // Journaliser la tentative échouée
            $this->auditService->logLoginFailed(
                $request->input('email'),
                $request
            );

            throw $e;
        }
    }

    /**
     * Déconnexion d'un utilisateur
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            // Journaliser l'audit
            $this->auditService->logLogout($user, $request);

            // Révoquer tous les tokens
            $this->tokenService->revokeAllTokens($user);
        }

        return response()->json([
            'success' => true,
            'message' => 'Déconnexion réussie.',
        ]);
    }

    /**
     * Rafraîchit un token d'authentification
     */
    public function refresh(RefreshTokenRequest $request): JsonResponse
    {
        $tokens = $this->tokenService->refreshToken(
            $request->input('refresh_token'),
            $request->input('device_name', 'web')
        );

        return response()->json([
            'success' => true,
            'message' => 'Token rafraîchi avec succès.',
            'data' => $tokens,
        ]);
    }

    /**
     * Récupère le profil de l'utilisateur connecté
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            $user->loadMissing(['role', 'company']);

            $tenant = app(TenantContext::class);
            $tenant->clear();
            $tenant->setPrincipal($user);

            try {
                $headerCompanyId = $request->header('X-Company-Id');
                $companyId = $headerCompanyId !== null && ctype_digit((string) $headerCompanyId)
                    ? (int) $headerCompanyId
                    : $user->company_id;

                $membership = $user->isPlatformAdmin() ? null : $user->membershipInCompany($companyId);
                if ($membership?->company) {
                    $tenant->setTenant($membership->company, $user, $membership);
                } elseif ($user->isPlatformAdmin() && $companyId !== null) {
                    $company = Company::withoutTenancy()->find($companyId);
                    if ($company) {
                        $tenant->setTenant($company, $user);
                    }
                }

                $companies = $user->isPlatformAdmin()
                    ? collect()
                    : CompanyUser::withoutTenancy()
                        ->with(['company', 'role'])
                        ->where('user_id', $user->id)
                        ->get()
                        ->map(fn ($m) => [
                            'id' => $m->company_id,
                            'name' => $m->company?->name,
                            'status' => $m->company?->status?->value,
                            'role' => $m->role?->name,
                        ])->values();

                return response()->json([
                    'success' => true,
                    'data' => (new UserResource($user))->additional([])->resolve($request) + [
                        'companies' => $companies,
                    ],
                ]);
            } finally {
                $tenant->clear();
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Non authentifié',
        ], 401);
    }
}
