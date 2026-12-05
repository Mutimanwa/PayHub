<?php

/**
 * Middleware de validation des clés API marchands (X-PUBLIC-KEY / X-SECRET-KEY).
 * Si aucun en-tête de clé n'est fourni, laisse Sanctum gérer le Bearer token.
 */

namespace App\Application\Http\Middleware;

use App\Domain\Identity\Services\ApiKeyService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class VerifyApiKeyMiddleware
{
    public function __construct(
        private readonly ApiKeyService $apiKeyService
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->bearerToken()) {
            return $next($request);
        }

        $publicKey = $request->header('X-PUBLIC-KEY');
        $secretKey = $request->header('X-SECRET-KEY');

        if (! $publicKey && ! $secretKey) {
            return $next($request);
        }

        if (! $publicKey || ! $secretKey) {
            return response()->json([
                'success' => false,
                'message' => ! $publicKey
                    ? 'Clé API publique requise (X-PUBLIC-KEY)'
                    : 'Clé API secrète requise (X-SECRET-KEY)',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $apiKey = $this->apiKeyService->validateApiKey($publicKey, $secretKey, $request->ip());

        if (! $apiKey) {
            return response()->json([
                'success' => false,
                'message' => 'Clé API invalide ou expirée',
            ], Response::HTTP_UNAUTHORIZED);
        }

        // Partagé avec le guard 'api-key' pour éviter une seconde vérification bcrypt.
        $request->attributes->set('payhub_api_key', $apiKey);
        $request->attributes->set('authenticated_company_id', $apiKey->company_id);

        return $next($request);
    }
}
