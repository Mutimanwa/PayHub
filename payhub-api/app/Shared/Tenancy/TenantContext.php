<?php

/**
 * Contexte de tenant (entreprise) de la requête ou du job courant.
 *
 * Enregistré comme service « scoped » dans le conteneur : il est résolu par
 * ResolveTenant (HTTP) ou explicitement via runForCompany() (webhooks PSP, jobs).
 * Aucune donnée n'y survit entre deux requêtes.
 */

namespace App\Shared\Tenancy;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use Closure;

class TenantContext
{
    private ?Company $company = null;

    private User|ApiKey|null $principal = null;

    private ?CompanyUser $membership = null;

    private int $bypassDepth = 0;

    public function clear(): void
    {
        $this->company = null;
        $this->principal = null;
        $this->membership = null;
        $this->bypassDepth = 0;
    }

    public function setPrincipal(User|ApiKey|null $principal): void
    {
        $this->principal = $principal;
    }

    public function setTenant(Company $company, User|ApiKey|null $principal = null, ?CompanyUser $membership = null): void
    {
        $this->company = $company;
        $this->membership = $membership;

        if ($principal !== null) {
            $this->principal = $principal;
        }
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    public function companyId(): ?int
    {
        return $this->company?->id;
    }

    public function hasTenant(): bool
    {
        return $this->company !== null;
    }

    /**
     * Indique si les Global Scopes Eloquent doivent filtrer sur l'entreprise courante.
     */
    public function shouldScope(): bool
    {
        return $this->company !== null && $this->bypassDepth === 0;
    }

    public function principal(): User|ApiKey|null
    {
        return $this->principal;
    }

    public function user(): ?User
    {
        return $this->principal instanceof User ? $this->principal : null;
    }

    public function apiKey(): ?ApiKey
    {
        return $this->principal instanceof ApiKey ? $this->principal : null;
    }

    public function membership(): ?CompanyUser
    {
        return $this->membership;
    }

    /**
     * Rôle effectif dans l'entreprise courante (issu de company_users).
     * Le rôle plateforme super_admin n'est jamais conféré via company_users.
     */
    public function role(): ?Role
    {
        $role = $this->membership?->role;

        if (! $role || $role->name === 'super_admin') {
            return null;
        }

        return $role;
    }

    /**
     * Un super administrateur plateforme est strictement un compte global
     * (users.company_id === null + rôle global super_admin), jamais un membre marchand.
     */
    public function isPlatformAdmin(): bool
    {
        return $this->principal instanceof User && $this->principal->isPlatformAdmin();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->principal instanceof ApiKey) {
            return $this->principal->hasPermission($permission);
        }

        if (! $this->principal instanceof User) {
            return false;
        }

        if ($this->principal->isPlatformAdmin()) {
            return true;
        }

        if (! $this->hasTenant()) {
            return false;
        }

        return $this->role()?->hasPermission($permission) ?? false;
    }

    /**
     * Désactive temporairement le filtrage par tenant (commandes admin explicites uniquement).
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function withoutTenancy(Closure $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }

    /**
     * Exécute un traitement (webhook entrant, job) dans le contexte d'une entreprise,
     * puis restaure systématiquement l'état précédent.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runForCompany(Company $company, Closure $callback, ?CompanyUser $membership = null): mixed
    {
        $previousCompany = $this->company;
        $previousPrincipal = $this->principal;
        $previousMembership = $this->membership;
        $previousBypass = $this->bypassDepth;

        $this->company = $company;
        $this->principal = null;
        $this->membership = $membership;
        $this->bypassDepth = 0;

        try {
            return $callback();
        } finally {
            $this->company = $previousCompany;
            $this->principal = $previousPrincipal;
            $this->membership = $previousMembership;
            $this->bypassDepth = $previousBypass;
        }
    }
}
