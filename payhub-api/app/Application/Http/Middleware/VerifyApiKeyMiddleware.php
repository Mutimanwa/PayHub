<?php

/**
 * Middleware pour vérifier les clés API
 * Supporte l'authentification par clé publique
 */
namespace App\Application\Http\Middleware;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Services\ApiKeyService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class VerifyApiKeyMiddleware
{
    public function __construct(
        private readonly ApiKeyService $apiKeyService
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        // Vérifier si l'utilisateur est déjà authentifié via Sanctum
        if ($request->user()) {
            return $next($request);
        }

        // Récupérer la clé publique
        $publicKey = $request->header('X-PUBLIC-KEY');

        if (!$publicKey) {
            return response()->json([
                'success' => false,
                'message' => 'Clé API publique requise (X-PUBLIC-KEY)',
            ], Response::HTTP_UNAUTHORIZED);
        }

        // Récupérer la clé secrète
        $secretKey = $request->header('X-SECRET-KEY');

        if (!$secretKey) {
            return response()->json([
                'success' => false,
                'message' => 'Clé API secrète requise (X-SECRET-KEY)',
            ], Response::HTTP_UNAUTHORIZED);
        }

        // Valider les clés
        $apiKey = $this->apiKeyService->validateApiKey(
            $publicKey,
            $secretKey,
            $request->ip()
        );

        if (!$apiKey) {
            return response()->json([
                'success' => false,
                'message' => 'Clé API invalide ou expirée',
            ], Response::HTTP_UNAUTHORIZED);
        }

        // Vérifier les permissions de la clé
        if (!$this->checkKeyPermissions($request, $apiKey)) {
            return response()->json([
                'success' => false,
                'message' => 'La clé API n\'a pas les permissions nécessaires',
            ], Response::HTTP_FORBIDDEN);
        }

        // Attacher l'entreprise à la requête
        $request->merge(['authenticated_company_id' => $apiKey->company_id]);

        return $next($request);
    }

    /**
     * Vérifie les permissions de la clé API
     */
    private function checkKeyPermissions(Request $request, ApiKey $apiKey): bool
    {
        $permissions = $apiKey->permissions;

        // Si la clé a toutes les permissions
        if (in_array('*', $permissions ?? [])) {
            return true;
        }

        // Récupérer la route actuelle
        $route = $request->route();

        if (!$route) {
            return false;
        }

        $action = $route->getAction();

        // Récupérer le nom de la permission requise
        $permissionName = $action['permission'] ?? null;

        if (!$permissionName) {
            return true; // Aucune permission requise
        }

        return in_array($permissionName, $permissions ?? []);
    }
}