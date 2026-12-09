<?php

/**
 * Repository pour les retraits
 */

namespace App\Domain\Payout\Repositories;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payout\Models\Payout;
use App\Shared\Enums\PayoutStatus;
use App\Shared\Support\SqlExpression;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PayoutRepository
{
    /**
     * Crée un nouveau retrait
     */
    public function create(array $data): Payout
    {
        return Payout::create($data);
    }

    /**
     * Trouve un retrait par son ID
     */
    public function findById(int $id): ?Payout
    {
        return Payout::find($id);
    }

    /**
     * Trouve un retrait par son UUID
     */
    public function findByUuid(string $uuid): ?Payout
    {
        return Payout::where('uuid', $uuid)->first();
    }

    /**
     * Trouve un retrait par sa référence
     */
    public function findByReference(string $reference): ?Payout
    {
        return Payout::where('reference', $reference)->first();
    }

    /**
     * Récupère les retraits d'une entreprise
     */
    public function getByCompanyId(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return Payout::forCompany($companyId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les retraits en attente
     */
    public function getPendingPayouts(): Collection
    {
        return Payout::pending()
            ->orderBy('created_at', 'asc')
            ->get();
    }

    /**
     * Récupère les retraits en traitement
     */
    public function getProcessingPayouts(): Collection
    {
        return Payout::processing()
            ->orderBy('created_at', 'asc')
            ->get();
    }

    /**
     * Met à jour un retrait
     */
    public function update(Payout $payout, array $data): Payout
    {
        $payout->fill($data);
        $payout->save();

        return $payout;
    }

    /**
     * Supprime un retrait
     */
    public function delete(Payout $payout): bool
    {
        return $payout->delete();
    }

    /**
     * Récupère les statistiques d'une entreprise
     */
    public function getStatsForCompany(int $companyId): array
    {
        $total = Payout::forCompany($companyId)->count();
        $completed = Payout::forCompany($companyId)
            ->where('status', PayoutStatus::COMPLETED->value)
            ->count();
        $pending = Payout::forCompany($companyId)
            ->whereIn('status', [PayoutStatus::PENDING->value, PayoutStatus::PROCESSING->value])
            ->count();
        $failed = Payout::forCompany($companyId)
            ->where('status', PayoutStatus::FAILED->value)
            ->count();

        $amountsByCurrency = Payout::forCompany($companyId)
            ->where('status', PayoutStatus::COMPLETED->value)
            ->selectRaw('currency, SUM(amount) as total_minor')
            ->groupBy('currency')
            ->pluck('total_minor', 'currency')
            ->map(fn ($v): int => (int) $v)
            ->all();

        $defaultCurrency = (string) (Company::withoutTenancy()->whereKey($companyId)->value('default_currency') ?? 'EUR');

        return [
            'total_payouts' => $total,
            'completed_payouts' => $completed,
            'pending_payouts' => $pending,
            'failed_payouts' => $failed,
            'currency' => $defaultCurrency,
            'total_amount' => $amountsByCurrency[$defaultCurrency] ?? 0,
            'total_amount_by_currency' => $amountsByCurrency,
            'success_rate' => $total > 0 ? round(($completed / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Récupère le montant total des retraits par mois et par devise (unités mineures entières).
     */
    public function getMonthlyStats(int $companyId, int $months = 12): array
    {
        $startDate = now()->subMonths($months)->startOfMonth();

        return Payout::forCompany($companyId)
            ->where('status', PayoutStatus::COMPLETED->value)
            ->where('processed_at', '>=', $startDate)
            ->selectRaw(SqlExpression::yearMonth('processed_at').' as month, currency, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('month', 'currency')
            ->orderBy('month', 'asc')
            ->get()
            ->map(fn ($row): array => [
                'month' => (string) $row->getAttribute('month'),
                'currency' => (string) $row->getAttribute('currency'),
                'count' => (int) $row->getAttribute('count'),
                'total' => (int) $row->getAttribute('total'),
            ])
            ->values()
            ->all();
    }
}
