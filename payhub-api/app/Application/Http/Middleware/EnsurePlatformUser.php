<?php

/**
 * Réserve les routes d'administration plateforme (/admin/*) aux comptes
 * globaux (company_id === null) dotés du rôle plateforme super_admin ou admin.
 */

namespace App\Application\Http\Middleware;

use App\Domain\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class EnsurePlatformUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AccessDeniedHttpException('Accès réservé à l\'administration de la plateforme.');
        }

        $isPlatformAccount = $user->company_id === null
            && in_array($user->role?->name, ['super_admin', 'admin'], true);

        if (! $isPlatformAccount) {
            throw new AccessDeniedHttpException('Accès réservé à l\'administration de la plateforme.');
        }

        return $next($request);
    }
}
