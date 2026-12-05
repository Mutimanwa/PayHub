<?php

/**
 * Middleware RBAC natif PayHub (remplace le middleware Spatie incompatible).
 * Fonctionne pour un User (Sanctum) comme pour une ApiKey (guard api-key).
 */

namespace App\Application\Http\Middleware;

use App\Domain\Identity\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $principal = $request->user();

        if (! $principal) {
            return response()->json([
                'success' => false,
                'message' => 'Non authentifié',
            ], 401);
        }

        if ($principal instanceof User && $principal->role?->name === 'super_admin') {
            return $next($request);
        }

        foreach ($permissions as $permission) {
            if ($principal->hasPermission($permission)) {
                return $next($request);
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Vous n\'avez pas la permission d\'effectuer cette action.',
        ], 403);
    }
}
