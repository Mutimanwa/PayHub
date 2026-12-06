<?php

/**
 * Résout et verrouille l'entreprise (tenant) de la requête authentifiée.
 *
 * Ordre de résolution :
 *  1. Clé API (guard api-key) → entreprise propriétaire de la clé, sans dérogation possible ;
 *  2. Sanctum → X-Company-Id, paramètre d'URL {company}/{companyId} ou body company_id,
 *     vérifiés entre eux puis contre company_users (sauf super_admin plateforme) ;
 *  3. À défaut → l'unique entreprise de l'utilisateur (ou users.company_id si membre).
 *
 * S'exécute AVANT SubstituteBindings et CheckPermission afin que le route model
 * binding et les permissions soient évalués dans le périmètre du tenant.
 */

namespace App\Application\Http\Middleware;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ResolveTenant
{
    public function __construct(
        private readonly TenantContext $tenantContext
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->tenantContext->clear();

        try {
            $principal = $request->user();

            if (! $principal instanceof User && ! $principal instanceof ApiKey) {
                throw new HttpException(401, 'Non authentifié');
            }

            $this->tenantContext->setPrincipal($principal);

            $requestedIds = $this->extractRequestedCompanyIds($request);

            if ($principal instanceof ApiKey) {
                $this->resolveForApiKey($principal, $requestedIds);
            } else {
                $this->resolveForUser($principal, $requestedIds);
            }

            $tenantId = $this->tenantContext->companyId();
            if ($tenantId !== null) {
                $request->attributes->set('payhub_tenant_company_id', $tenantId);
            }

            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }

    /**
     * @return list<int>
     */
    private function extractRequestedCompanyIds(Request $request): array
    {
        $rawValues = [];

        if ($request->headers->has('X-Company-Id')) {
            $rawValues['header'] = $request->header('X-Company-Id');
        }

        foreach (['company', 'companyId'] as $routeKey) {
            $value = $request->route($routeKey);
            if ($value instanceof Company) {
                $value = $value->getKey();
            }
            if ($value !== null && $value !== '') {
                $rawValues['route'] = $value;
            }
        }

        // Les routes /companies/{company} ciblent la fiche elle-même : company_id
        // n'y est pas un filtre additionnel.
        if (! $request->routeIs('companies.*') && $request->has('company_id') && $request->input('company_id') !== null && $request->input('company_id') !== '') {
            $rawValues['input'] = $request->input('company_id');
        }

        $ids = [];
        foreach ($rawValues as $source => $raw) {
            if (! is_scalar($raw) || filter_var($raw, FILTER_VALIDATE_INT) === false || (int) $raw < 1) {
                throw new BadRequestHttpException('Identifiant d\'entreprise invalide ('.$source.').');
            }

            $ids[$source] = (int) $raw;
        }

        $unique = array_values(array_unique($ids));

        if (count($unique) > 1) {
            throw new AccessDeniedHttpException('Identifiant d\'entreprise incohérent entre l\'en-tête X-Company-Id, l\'URL et la requête.');
        }

        return $unique;
    }

    /**
     * @param  list<int>  $requestedIds
     */
    private function resolveForApiKey(ApiKey $apiKey, array $requestedIds): void
    {
        /** @var Company|null $company */
        $company = Company::withoutTenancy()->find($apiKey->company_id);

        if (! $company || $company->status->isBlocking()) {
            throw new AccessDeniedHttpException('L\'entreprise associée à cette clé API est suspendue ou inactive.');
        }

        if ($requestedIds !== [] && $requestedIds[0] !== (int) $company->id) {
            throw new AccessDeniedHttpException('Cette clé API ne permet pas d\'accéder à l\'entreprise demandée.');
        }

        $this->tenantContext->setTenant($company, $apiKey);
    }

    /**
     * @param  list<int>  $requestedIds
     */
    private function resolveForUser(User $user, array $requestedIds): void
    {
        $targetId = $requestedIds[0] ?? null;

        if ($targetId !== null) {
            if ($user->isPlatformAdmin()) {
                /** @var Company $company */
                $company = Company::withoutTenancy()->findOrFail($targetId);
                $this->tenantContext->setTenant($company, $user);

                return;
            }

            $membership = $this->findMembership($user, $targetId);

            if (! $membership) {
                // 404 si l'entreprise n'existe pas, 403 si elle existe mais n'est pas accessible.
                Company::withoutTenancy()->findOrFail($targetId);

                throw new AccessDeniedHttpException('Vous n\'appartenez pas à cette entreprise.');
            }

            $this->activateMembership($user, $membership);

            return;
        }

        if ($user->isPlatformAdmin()) {
            // Contexte plateforme global (/admin/*, /companies, /providers).
            return;
        }

        $memberships = CompanyUser::withoutTenancy()
            ->with(['company', 'role.permissions'])
            ->where('user_id', $user->id)
            ->get();

        if ($memberships->count() === 1) {
            /** @var CompanyUser $membership */
            $membership = $memberships->first();
            $this->activateMembership($user, $membership);

            return;
        }

        if ($memberships->count() > 1) {
            $default = $user->company_id !== null
                ? $memberships->firstWhere('company_id', $user->company_id)
                : null;

            if ($default instanceof CompanyUser) {
                $this->activateMembership($user, $default);

                return;
            }

            if ($this->requiresTenant($user)) {
                throw new BadRequestHttpException('En-tête X-Company-Id requis pour sélectionner une entreprise.');
            }

            return;
        }

        // Aucun rattachement : uniquement toléré sur les routes transverses
        // (la vérification permission:* refusera ensuite toute action métier).
        if ($this->requiresTenant($user)) {
            throw new AccessDeniedHttpException('Aucune entreprise associée à ce compte.');
        }
    }

    private function findMembership(User $user, int $companyId): ?CompanyUser
    {
        /** @var CompanyUser|null $membership */
        $membership = CompanyUser::withoutTenancy()
            ->with(['company', 'role.permissions'])
            ->where('user_id', $user->id)
            ->where('company_id', $companyId)
            ->first();

        if ($membership) {
            return $membership;
        }

        // Compatibilité ascendante : compte historique rattaché via users.company_id
        // sans ligne company_users (rôle super_admin strictement exclu).
        if ((int) $user->company_id === $companyId && $user->role && $user->role->name !== 'super_admin') {
            /** @var CompanyUser $created */
            $created = CompanyUser::withoutTenancy()->create([
                'company_id' => $companyId,
                'user_id' => $user->id,
                'role_id' => $user->role_id,
                'joined_at' => now(),
            ]);

            return $created->load(['company', 'role.permissions']);
        }

        return null;
    }

    private function activateMembership(User $user, CompanyUser $membership): void
    {
        $company = $membership->company;

        if (! $company || $company->status->isBlocking()) {
            if (request()->isMethod('GET') || request()->isMethod('HEAD') || request()->routeIs('companies.*')) {
                // Lecture seule autorisée pour consultation comptable / statut du compte.
            } else {
                throw new AccessDeniedHttpException('Cette entreprise est suspendue ou inactive.');
            }
        }

        if ($company) {
            $this->tenantContext->setTenant($company, $user, $membership);
        }
    }

    private function requiresTenant(User $user): bool
    {
        $routeName = (string) request()->route()?->getName();

        foreach (['companies.', 'providers.', 'roles.', 'permissions.', 'developer.docs', 'developer.sdks'] as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                return false;
            }
        }

        return true;
    }
}
