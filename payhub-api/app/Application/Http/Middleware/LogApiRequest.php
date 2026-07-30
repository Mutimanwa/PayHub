<?php

/**
 * Middleware pour journaliser les requêtes API
 */
namespace App\Application\Http\Middleware;

use App\Domain\Audit\Services\AuditService;
use App\Shared\Enums\AuditAction;
use App\Shared\Enums\AuditResourceType;
use Closure;
use Illuminate\Http\Request;

class LogApiRequest
{
    public function __construct(
        private readonly AuditService $auditService
    ) {}

    public function handle(Request $request, Closure $next)
    {
        // Log des requêtes sensibles
        $this->logSensitiveRequest($request);

        return $next($request);
    }

    /**
     * Journalise les requêtes sensibles
     */
    private function logSensitiveRequest(Request $request): void
    {
        $sensitiveEndpoints = [
            'login' => AuditAction::LOGIN->value,
            'logout' => AuditAction::LOGOUT->value,
            'register' => 'user_registered',
            'password/reset' => 'password_reset',
            'api-keys' => 'api_key_action',
            'payments' => 'payment_action',
            'refunds' => 'refund_action',
        ];

        $path = $request->path();

        foreach ($sensitiveEndpoints as $endpoint => $action) {
            if (str_contains($path, $endpoint)) {
                $this->auditService->logWithRequest(
                    $action,
                    AuditResourceType::SYSTEM->value,
                    null,
                    $request->user()?->company_id,
                    $request->user()?->id,
                    [
                        'method' => $request->method(),
                        'path' => $request->path(),
                        'params' => $request->except(['password', 'password_confirmation']),
                    ],
                    $request
                );
                break;
            }
        }
    }
}