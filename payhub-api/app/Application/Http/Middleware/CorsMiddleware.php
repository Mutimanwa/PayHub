<?php

/**
 * Middleware pour gérer le CORS
 */
namespace App\Application\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CorsMiddleware
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        // Ajouter les headers CORS
        $response->headers->set('Access-Control-Allow-Origin', $this->getAllowedOrigins());
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, X-PUBLIC-KEY, X-SECRET-KEY, X-Webhook-Signature, X-Request-Id');
        $response->headers->set('Access-Control-Allow-Credentials', 'true');
        $response->headers->set('Access-Control-Max-Age', '86400');

        return $response;
    }

    /**
     * Récupère les origines autorisées
     */
    private function getAllowedOrigins(): string
    {
        $allowed = config('cors.allowed_origins', ['*']);

        if (in_array('*', $allowed)) {
            return '*';
        }

        return implode(', ', $allowed);
    }
}