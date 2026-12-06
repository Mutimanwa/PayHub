<?php

/**
 * Middleware unique de métrologie des requêtes API.
 * Ajoute un X-Request-Id et persiste les métriques APRÈS l'envoi de la réponse (terminate),
 * sans jamais journaliser les corps de requêtes ni les secrets.
 */

namespace App\Application\Http\Middleware;

use App\Domain\Audit\Services\AuditService;
use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\User;
use App\Domain\Monitoring\Models\ApiRequest;
use App\Shared\Enums\AuditAction;
use App\Shared\Enums\AuditResourceType;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class LogApiRequestMiddleware
{
    private float $startTime = 0.0;

    private string $requestId = '';

    public function __construct(
        private readonly AuditService $auditService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->startTime = microtime(true);
        $this->requestId = $request->header('X-Request-Id') ?: 'req_'.Str::random(20);

        $request->attributes->set('request_id', $this->requestId);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $this->requestId);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $duration = (int) ((microtime(true) - $this->startTime) * 1000);
            $principal = $request->user();

            $userId = $principal instanceof User ? $principal->id : null;
            $apiKey = $principal instanceof ApiKey
                ? $principal
                : $request->attributes->get('payhub_api_key');

            $companyId = $request->attributes->get('payhub_tenant_company_id')
                ?? ($principal instanceof User ? $principal->company_id : $apiKey?->company_id);

            ApiRequest::create([
                'company_id' => $companyId,
                'api_key_id' => $apiKey?->id,
                'method' => $request->method(),
                'endpoint' => substr($request->path(), 0, 255),
                'ip_address' => $request->ip(),
                'response_code' => $response->getStatusCode(),
                'duration_ms' => $duration,
                'created_at' => now(),
            ]);

            if ($response->getStatusCode() >= 500) {
                $this->auditService->logWithRequest(
                    AuditAction::API_ERROR->value,
                    AuditResourceType::SYSTEM->value,
                    null,
                    $companyId,
                    $userId,
                    [
                        'request_id' => $this->requestId,
                        'method' => $request->method(),
                        'path' => substr($request->path(), 0, 255),
                        'status' => $response->getStatusCode(),
                        'duration_ms' => $duration,
                    ],
                    $request
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Échec de la journalisation de la requête API', [
                'request_id' => $this->requestId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
