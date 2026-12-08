<?php

/**
 * Global Scope Eloquent d'isolation par entreprise (D1 / D2).
 */

namespace App\Shared\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class CompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenant = app(TenantContext::class);

        if (! $tenant->shouldScope()) {
            return;
        }

        $companyId = $tenant->companyId();

        if ($companyId === null) {
            return;
        }

        if (method_exists($model, 'applyTenantScope')) {
            $model->applyTenantScope($builder, $companyId);

            return;
        }

        $builder->where($model->qualifyColumn('company_id'), $companyId);
    }
}
