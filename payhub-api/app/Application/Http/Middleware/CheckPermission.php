<?php

/**
 * Middleware RBAC natif PayHub (remplace le middleware Spatie incompatible).
 * Évalue les permissions du rôle DANS L'ENTREPRISE COURANTE (company_users)
 * pour un User Sanctum, ou les scopes de la clé pour le guard api-key.
 */

namespace App\Application\Http\Middleware;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\User;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function __construct(
        private readonly TenantContext $tenantContext
    ) {}

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $principal = $request->user();

        if (! $principal instanceof User && ! $principal instanceof ApiKey) {
            return response()->json([
                'success' => false,
                'message' => 'Non authentifié',
            ], 401);
        }

        if ($principal instanceof User && $principal->isPlatformAdmin()) {
            return $next($request);
        }

        if (! $this->tenantContext->hasTenant()) {
            return response()->json([
                'success' => false,
                'message' => 'Un contexte entreprise valide est requis pour cette action.',
            ], 403);
        }

        foreach ($permissions as $permission) {
            if ($this->tenantContext->hasPermission($permission)) {
                return $next($request);
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Vous n\'avez pas la permission d\'effectuer cette action.',
        ], 403);
    }
}
