<?php

/**
 * Contrôleur d'authentification
 * Gère l'inscription, la connexion et la déconnexion
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Auth\ChangePasswordRequest;
use App\Application\Http\Requests\Auth\ForgotPasswordRequest;
use App\Application\Http\Requests\Auth\LoginRequest;
use App\Application\Http\Requests\Auth\RegisterRequest;
use App\Application\Http\Requests\Auth\ResetPasswordRequest;
use App\Application\Http\Resources\UserResource;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuthService;
use App\Domain\Identity\Services\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly TokenService $tokenService
    ) {}

    /**
     * Inscription d'un nouvel utilisateur
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->register($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Inscription réussie. Veuillez vous connecter.',
            'data' => new UserResource($user),
        ], 201);
    }

    /**
     * Connexion d'un utilisateur
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->authService->authenticate($request->only(['email', 'password']));

        $tokens = $this->tokenService->createToken(
            $user,
            $request->input('device_name', 'web')
        );

        return response()->json([
            'success' => true,
            'message' => 'Connexion réussie.',
            'data' => [
                'user' => new UserResource($user),
                'tokens' => $tokens,
            ],
        ]);
    }

    /**
     * Déconnexion d'un utilisateur
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            $this->tokenService->revokeAllTokens($user);
        }

        return response()->json([
            'success' => true,
            'message' => 'Déconnexion réussie.',
        ]);
    }

    /**
     * Rafraîchir un token d'authentification
     */
    public function refresh(Request $request): JsonResponse
    {
        $request->validate([
            'refresh_token' => ['required', 'string'],
        ]);

        $tokens = $this->tokenService->refreshToken(
            $request->input('refresh_token'),
            $request->input('device_name', 'web')
        );

        return response()->json([
            'success' => true,
            'message' => 'Token rafraîchi avec succès.',
            'data' => [
                'tokens' => $tokens,
            ],
        ]);
    }

    /**
     * Récupérer le profil de l'utilisateur connecté
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => new UserResource($request->user()),
        ]);
    }

    /**
     * Demande de réinitialisation de mot de passe
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $token = $this->authService->generatePasswordResetToken($request->validated('email'));

        // TODO (M3): envoyer le lien par notification email en queue au lieu d'exposer le token en local.
        $payload = [];
        if ($token !== null && app()->environment(['local', 'testing'])) {
            $payload['reset_token'] = $token;
        }

        return response()->json([
            'success' => true,
            'message' => 'Si cet email existe, un lien de réinitialisation a été généré.',
            'data' => $payload ?: null,
        ]);
    }

    /**
     * Réinitialise le mot de passe avec un token valide
     */
    public function resetPassword(ResetPasswordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $this->authService->resetPassword(
            $validated['email'],
            $validated['token'],
            $validated['password']
        );

        $user = User::where('email', $validated['email'])->first();
        if ($user) {
            $this->tokenService->revokeAllTokens($user);
        }

        return response()->json([
            'success' => true,
            'message' => 'Mot de passe réinitialisé avec succès.',
        ]);
    }

    /**
     * Change le mot de passe de l'utilisateur connecté
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User || ! Hash::check($request->validated('current_password'), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Le mot de passe actuel est incorrect.'],
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($request->validated('password')),
        ])->save();

        $this->tokenService->revokeAllTokens($user);

        return response()->json([
            'success' => true,
            'message' => 'Mot de passe modifié avec succès. Veuillez vous reconnecter.',
        ]);
    }
}
