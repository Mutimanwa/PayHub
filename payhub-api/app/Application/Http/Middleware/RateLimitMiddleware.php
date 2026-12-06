<?php

/**
 * Middleware de limitation de débit
 * Applique des limites de requêtes par entreprise
 */

namespace App\Application\Http\Middleware;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\User;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class RateLimitMiddleware
{
    public function __construct(
        private readonly RateLimiter $rateLimiter
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, $maxAttempts = 100, $decayMinutes = 1): mixed
    {
        // Récupérer l'identifiant de l'entreprise
        $companyId = $this->getCompanyId($request);
        $key = $this->resolveRequestSignature($request, $companyId);

        // Si aucune entreprise n'est identifiée, utiliser l'IP
        if (! $companyId) {
            $key = $request->ip();
            $maxAttempts = 60; // Limite plus stricte pour les non authentifiés
        }

        // Vérifier le rate limit
        if ($this->rateLimiter->tooManyAttempts($key, $maxAttempts)) {
            $retryAfter = $this->rateLimiter->availableIn($key);

            // Journaliser l'événement
            Log::warning('Rate limit exceeded', [
                'ip' => $request->ip(),
                'company_id' => $companyId,
                'path' => $request->path(),
                'method' => $request->method(),
                'retry_after' => $retryAfter,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Trop de requêtes. Veuillez réessayer dans '.$retryAfter.' secondes.',
                'retry_after' => $retryAfter,
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        // Incrémenter le compteur
        $this->rateLimiter->hit($key, $decayMinutes * 60);

        // Ajouter les headers de rate limit
        $response = $next($request);

        $response->headers->set('X-RateLimit-Limit', $maxAttempts);
        $response->headers->set('X-RateLimit-Remaining', $this->rateLimiter->remaining($key, $maxAttempts));
        $response->headers->set('X-RateLimit-Reset', $this->rateLimiter->availableIn($key));

        return $response;
    }

    /**
     * Récupère l'ID de l'entreprise
     */
    private function getCompanyId(Request $request): ?int
    {
        // Uniquement le tenant authentifié : jamais company_id du body ou de l'URL (falsifiable).
        $tenantId = app(TenantContext::class)->companyId();
        if ($tenantId !== null) {
            return $tenantId;
        }

        $apiKey = $request->attributes->get('payhub_api_key');
        if ($apiKey instanceof ApiKey) {
            return (int) $apiKey->company_id;
        }

        $user = $request->user();

        return $user instanceof User && $user->company_id !== null ? (int) $user->company_id : null;
    }

    /**
     * Résout la signature de la requête
     */
    private function resolveRequestSignature(Request $request, ?int $companyId): string
    {
        if ($companyId) {
            return 'rate_limit:company_'.$companyId.':'.$request->ip();
        }

        return 'rate_limit:ip_'.$request->ip();
    }
}
