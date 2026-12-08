<?php

declare(strict_types=1);

namespace App\Application\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde du « shell » HTML de la console marchande.
 *
 * La console est un client de l'API : l'authentification réelle (Bearer token) est
 * validée par `/api/v1`. Ce middleware ne fait donc **aucune** vérification de
 * credentials ; il ajoute les en-têtes de durcissement et marque la requête comme
 * écran de console.
 *
 * Note : si l'on souhaite verrouiller le rendu HTML derrière une session Laravel,
 * c'est ici qu'il faut ajouter `auth` — le frontend M5 n'utilise pas de session.
 */
class ConsoleShell
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('payhub_console', true);

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');

        // Les jetons restent en mémoire : pas de cache intermédiaire pour les écrans.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
