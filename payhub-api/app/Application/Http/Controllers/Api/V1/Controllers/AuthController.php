<?php

/**
 * Contrôleur d'authentification
 * Gère l'inscription, la connexion et la déconnexion
 */
namespace App\Application\Http\Controllers\Api\V1\Controllers;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Auth\LoginRequest;
use App\Application\Http\Requests\Auth\RegisterRequest;
use App\Application\Http\Resources\UserResource;
use App\Domain\Identity\Services\AuthService;
use App\Domain\Identity\Services\TokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly TokenService $tokenService
    ) {}

    /**
     * Inscription d'un nouvel utilisateur
     * 
     * @param RegisterRequest $request
     * @return JsonResponse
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
     * 
     * @param LoginRequest $request
     * @return JsonResponse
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
     * 
     * @param Request $request
     * @return JsonResponse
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
     * 
     * @param Request $request
     * @return JsonResponse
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
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => new UserResource($request->user()),
        ]);
    }
}