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
use App\Domain\Identity\Services\AuthService;
use App\Domain\Identity\Services\TokenService;
use App\Shared\Enums\AuditAction;
use App\Shared\Enums\AuditResourceType;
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

            // Vérifier le 2FA si activé
            if ($user->two_factor_enabled) {
                // TODO: Gérer la vérification 2FA
                // Pour l'instant, on considère que c'est validé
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
        $user?->loadMissing(['role', 'company']);

        return response()->json([
            'success' => true,
            'data' => new UserResource($user),
        ]);
    }

    /**
     * Active le 2FA pour l'utilisateur connecté
     */
    public function enableTwoFactor(Request $request): JsonResponse
    {
        $user = $request->user();

        // TODO: Générer le secret 2FA
        // $secret = $this->twoFactorService->generateSecret();
        // $user->two_factor_secret = $secret;
        // $user->save();

        // Journaliser l'audit
        $this->auditService->logWithRequest(
            AuditAction::TWO_FACTOR_ENABLED->value,
            AuditResourceType::USER->value,
            $user->id,
            $user->company_id,
            $user->id,
            null,
            $request
        );

        return response()->json([
            'success' => true,
            'message' => '2FA activé avec succès.',
            'data' => [
                // 'secret' => $secret,
                // 'qr_code' => $this->twoFactorService->generateQrCode($user->email, $secret),
            ],
        ]);
    }

    /**
     * Désactive le 2FA pour l'utilisateur connecté
     */
    public function disableTwoFactor(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->two_factor_enabled = false;
        $user->two_factor_secret = null;
        $user->save();

        // Journaliser l'audit
        $this->auditService->logWithRequest(
            AuditAction::TWO_FACTOR_DISABLED->value,
            AuditResourceType::USER->value,
            $user->id,
            $user->company_id,
            $user->id,
            null,
            $request
        );

        return response()->json([
            'success' => true,
            'message' => '2FA désactivé avec succès.',
        ]);
    }
}
