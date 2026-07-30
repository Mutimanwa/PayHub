<?php

/**
 * Middleware pour journaliser les requêtes API
 */
namespace App\Application\Http\Middleware;

use App\Domain\Audit\Services\AuditService;
use App\Domain\Identity\Models\ApiKey;
use App\Domain\Monitoring\Models\ApiRequest;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LogApiRequestMiddleware
{
    public function __construct(
        private readonly AuditService $auditService
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $startTime = microtime(true);

        // Générer un ID de requête unique
        $requestId = $this->generateRequestId();
        $request->headers->set('X-Request-Id', $requestId);

        // Traiter la requête
        $response = $next($request);

        // Calculer le temps d'exécution
        $duration = (int) ((microtime(true) - $startTime) * 1000);

        // Journaliser la requête
        $this->logRequest($request, $response, $duration, $requestId);

        // Ajouter l'ID de requête dans la réponse
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }

    /**
     * Génère un ID de requête unique
     */
    private function generateRequestId(): string
    {
        return 'req_' . Str::random(16) . '_' . time();
    }

    /**
     * Journalise la requête
     */
    private function logRequest(Request $request, $response, int $duration, string $requestId): void
    {
        try {
            $user = $request->user();
            $companyId = $user?->company_id;

            // Récupérer la clé API si utilisée
            $apiKeyId = null;
            if ($request->hasHeader('X-PUBLIC-KEY')) {
                $publicKey = $request->header('X-PUBLIC-KEY');
                $apiKey = ApiKey::where('public_key', $publicKey)->first();
                if ($apiKey) {
                    $apiKeyId = $apiKey->id;
                    // Mettre à jour la date de dernière utilisation
                    $apiKey->markAsUsed();
                }
            }

            // Créer le log
            ApiRequest::create([
                'company_id' => $companyId,
                'api_key_id' => $apiKeyId,
                'method' => $request->method(),
                'endpoint' => $request->path(),
                'ip_address' => $request->ip(),
                'response_code' => $response->status(),
                'duration_ms' => $duration,
                'created_at' => now(),
            ]);

            // Si c'est une erreur 4xx ou 5xx, journaliser dans l'audit
            if ($response->status() >= 400) {
                $this->auditService->logWithRequest(
                    'api_error',
                    'api_request',
                    null,
                    $companyId,
                    $user?->id,
                    [
                        'request_id' => $requestId,
                        'method' => $request->method(),
                        'path' => $request->path(),
                        'status' => $response->status(),
                        'duration' => $duration,
                    ],
                    $request
                );
            }
        } catch (\Exception $e) {
            // Ignorer les erreurs de logging pour ne pas bloquer la requête
            \Illuminate\Support\Facades\Log::error('Failed to log API request', [
                'error' => $e->getMessage(),
                'request_id' => $requestId,
            ]);
        }
    }
}