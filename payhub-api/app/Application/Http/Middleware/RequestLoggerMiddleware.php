<?php

/**
 * Middleware pour logger les requêtes
 */
namespace App\Application\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RequestLoggerMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        // Log pour les requêtes sensibles
        $sensitivePaths = [
            'login',
            'register',
            'password',
            'payment',
            'refund',
            'payout',
        ];

        $path = $request->path();

        foreach ($sensitivePaths as $sensitivePath) {
            if (str_contains($path, $sensitivePath)) {
                $this->logSensitiveRequest($request);
                break;
            }
        }

        return $next($request);
    }

    /**
     * Journalise une requête sensible
     */
    private function logSensitiveRequest(Request $request): void
    {
        $user = $request->user();
        $data = [
            'method' => $request->method(),
            'path' => $request->path(),
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ];

        if ($user) {
            $data['user_id'] = $user->id;
            $data['user_email'] = $user->email;
            $data['company_id'] = $user->company_id;
        }

        Log::channel('security')->info('Sensitive request', $data);
    }
}