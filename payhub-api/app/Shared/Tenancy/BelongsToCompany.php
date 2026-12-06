<?php

/**
 * Trait d'isolation multi-tenant pour les modèles rattachés à une entreprise.
 *
 * - Filtre toutes les requêtes Eloquent sur le TenantContext courant ;
 * - Renseigne automatiquement company_id à la création si absent ;
 * - Refuse toute écriture déclarant explicitement un autre company_id que le
 *   tenant courant (défense en profondeur contre les IDOR côté services).
 *
 * Personnalisation possible sur le modèle :
 * - tenancyIncludesGlobalRecords(): bool  → inclut les lignes company_id IS NULL (règles globales)
 * - tenancyRelationPath(): ?string        → filtre via whereHas('payment'|'wallet'|...)
 * - applyTenantScope(Builder, int): void  → logique de scope sur mesure (Company, User)
 *
 * @mixin Model
 */

namespace App\Shared\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::creating(function ($model): void {
            if (! $model->usesDirectCompanyIdForTenancy()) {
                return;
            }

            $tenant = app(TenantContext::class);

            if (! $tenant->shouldScope()) {
                return;
            }

            $companyId = $tenant->companyId();
            $column = $model->tenancyCompanyIdColumn();
            $current = $model->getAttribute($column);

            if ($current === null) {
                if (! $model->tenancyAutoFillCompanyId()) {
                    return;
                }

                $model->setAttribute($column, $companyId);

                return;
            }

            if ((int) $current !== $companyId && $model->tenancyStrictOnCreate()) {
                throw new InvalidArgumentException(sprintf(
                    'Tentative de création de %s pour l\'entreprise %s hors du tenant courant (%d).',
                    $model::class,
                    (string) $current,
                    $companyId
                ));
            }
        });
    }

    /**
     * Applique la contrainte SQL du tenant sur la requête.
     *
     * @param  Builder<Model>  $query
     */
    public function applyTenantScope(Builder $query, int $companyId): void
    {
        if ($this instanceof Model && method_exists($this, 'tenancySelfScoped') && $this->tenancySelfScoped()) {
            $query->where($this->qualifyColumn($this->getKeyName()), $companyId);

            return;
        }

        if ($relation = $this->tenancyRelationPath()) {
            $query->whereHas($relation, function (Builder $related) use ($companyId): void {
                $related->withoutGlobalScope(CompanyScope::class)
                    ->where($related->getModel()->qualifyColumn('company_id'), $companyId);
            });

            return;
        }

        $column = $this->qualifyColumn($this->tenancyCompanyIdColumn());

        if ($this->tenancyIncludesGlobalRecords()) {
            $query->where(function (Builder $q) use ($column, $companyId): void {
                $q->where($column, $companyId)->orWhereNull($column);
            });

            return;
        }

        $query->where($column, $companyId);
    }

    public function tenancyCompanyIdColumn(): string
    {
        return 'company_id';
    }

    public function tenancyRelationPath(): ?string
    {
        return null;
    }

    public function tenancyIncludesGlobalRecords(): bool
    {
        return false;
    }

    public function tenancyAutoFillCompanyId(): bool
    {
        return true;
    }

    public function tenancyStrictOnCreate(): bool
    {
        return true;
    }

    public function usesDirectCompanyIdForTenancy(): bool
    {
        if ($this instanceof Model && method_exists($this, 'tenancySelfScoped') && $this->tenancySelfScoped()) {
            return false;
        }

        return $this->tenancyRelationPath() === null;
    }

    /**
     * Désactive explicitement le scope tenant pour une requête précise (admin/support uniquement).
     *
     * @return Builder<static>
     */
    public static function withoutTenancy(): Builder
    {
        return static::query()->withoutGlobalScope(CompanyScope::class);
    }
}
