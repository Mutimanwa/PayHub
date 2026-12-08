<?php

declare(strict_types=1);

/**
 * Repository pour les règles de frais
 */

namespace App\Domain\Fee\Repositories;

use App\Domain\Fee\Models\FeeRule;
use App\Shared\Support\Currency;
use Illuminate\Support\Collection;

class FeeRepository
{
    public function create(array $data): FeeRule
    {
        return FeeRule::create($data);
    }

    public function findById(int $id): ?FeeRule
    {
        return FeeRule::find($id);
    }

    public function getByCompanyId(int $companyId): Collection
    {
        return FeeRule::withoutTenancy()
            ->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'))
            ->active()
            ->get();
    }

    public function getByProviderId(int $providerId): Collection
    {
        return FeeRule::withoutTenancy()
            ->forProvider($providerId)
            ->active()
            ->get();
    }

    /**
     * Sélectionne la règle la plus spécifique pour (entreprise, PSP, type, devise).
     * Une règle libellée dans une autre devise n'est JAMAIS appliquée (fixed_amount BIF != USD).
     */
    public function findApplicableRule(
        int $companyId,
        ?int $providerId,
        string $type,
        string $currency,
        ?string $paymentMethod = null,
    ): ?FeeRule {
        $currency = Currency::normalize($currency);
        $method = $paymentMethod !== null && trim($paymentMethod) !== '' ? strtolower(trim($paymentMethod)) : null;

        // Une règle ciblant une méthode précise est prioritaire sur une règle « toutes méthodes »
        // au sein d'un même niveau de spécificité ; à méthode égale : priority DESC, id DESC.
        $base = fn () => FeeRule::withoutTenancy()
            ->byType($type)
            ->byCurrency($currency)
            ->active()
            ->where(function ($q) use ($method): void {
                $q->whereNull('payment_method');
                if ($method !== null) {
                    $q->orWhereRaw('LOWER(payment_method) = ?', [$method]);
                }
            })
            ->orderByRaw('CASE WHEN payment_method IS NULL THEN 0 ELSE 1 END DESC')
            ->orderByDesc('priority')
            ->orderByDesc('id');

        if ($providerId !== null) {
            $specific = $base()
                ->where('company_id', $companyId)
                ->where('provider_id', $providerId)
                ->first();

            if ($specific !== null) {
                return $specific;
            }
        }

        $companyRule = $base()
            ->where('company_id', $companyId)
            ->whereNull('provider_id')
            ->first();

        if ($companyRule !== null) {
            return $companyRule;
        }

        if ($providerId !== null) {
            $globalProviderRule = $base()
                ->whereNull('company_id')
                ->where('provider_id', $providerId)
                ->first();

            if ($globalProviderRule !== null) {
                return $globalProviderRule;
            }
        }

        return $base()
            ->whereNull('company_id')
            ->whereNull('provider_id')
            ->first();
    }

    public function getSpecificRule(int $companyId, int $providerId, string $type, string $currency = 'EUR'): ?FeeRule
    {
        return FeeRule::withoutTenancy()
            ->forCompany($companyId)
            ->forProvider($providerId)
            ->byType($type)
            ->byCurrency($currency)
            ->active()
            ->first();
    }

    public function getDefaultRule(string $type, string $currency = 'EUR'): ?FeeRule
    {
        return FeeRule::withoutTenancy()
            ->whereNull('company_id')
            ->whereNull('provider_id')
            ->byType($type)
            ->byCurrency($currency)
            ->active()
            ->first();
    }

    public function update(FeeRule $rule, array $data): FeeRule
    {
        $rule->fill($data);
        $rule->save();

        return $rule;
    }

    public function delete(FeeRule $rule): bool
    {
        return (bool) $rule->delete();
    }

    public function activate(int $id): void
    {
        FeeRule::withoutTenancy()->where('id', $id)->update(['is_active' => true]);
    }

    public function deactivate(int $id): void
    {
        FeeRule::withoutTenancy()->where('id', $id)->update(['is_active' => false]);
    }
}
