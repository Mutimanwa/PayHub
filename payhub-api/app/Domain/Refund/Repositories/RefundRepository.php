<?php

/**
 * Repository pour les remboursements
 */

namespace App\Domain\Refund\Repositories;

use App\Domain\Merchant\Models\Company;
use App\Domain\Refund\Models\Refund;
use App\Shared\Enums\RefundStatus;
use App\Shared\Support\SqlExpression;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class RefundRepository
{
    /**
     * Crée un nouveau remboursement
     */
    public function create(array $data): Refund
    {
        return Refund::create($data);
    }

    /**
     * Trouve un remboursement par son ID
     */
    public function findById(int $id): ?Refund
    {
        return Refund::find($id);
    }

    /**
     * Trouve un remboursement par son UUID
     */
    public function findByUuid(string $uuid): ?Refund
    {
        return Refund::where('uuid', $uuid)->first();
    }

    /**
     * Trouve un remboursement par sa référence
     */
    public function findByReference(string $reference): ?Refund
    {
        return Refund::where('reference', $reference)->first();
    }

    /**
     * Récupère les remboursements d'un paiement
     */
    public function getByPaymentId(int $paymentId): Collection
    {
        return Refund::forPayment($paymentId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Récupère les remboursements d'une entreprise
     */
    public function getByCompanyId(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les remboursements en attente
     */
    public function getPendingRefunds(): Collection
    {
        return Refund::pending()
            ->orderBy('created_at', 'asc')
            ->get();
    }

    /**
     * Met à jour un remboursement
     */
    public function update(Refund $refund, array $data): Refund
    {
        $refund->fill($data);
        $refund->save();

        return $refund;
    }

    /**
     * Supprime un remboursement
     */
    public function delete(Refund $refund): bool
    {
        return $refund->delete();
    }

    /**
     * Récupère les statistiques de remboursement d'une entreprise
     */
    public function getStatsForCompany(int $companyId): array
    {
        $base = fn () => Refund::withoutTenancy()
            ->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->where('payments.company_id', $companyId);

        $total = $base()->count();
        $successful = (clone $base())->where('refunds.status', RefundStatus::SUCCESS->value)->count();
        $pending = (clone $base())->whereIn('refunds.status', [RefundStatus::PENDING->value, RefundStatus::PROCESSING->value])->count();
        $failed = (clone $base())->where('refunds.status', RefundStatus::FAILED->value)->count();

        $amountsByCurrency = (clone $base())
            ->where('refunds.status', RefundStatus::SUCCESS->value)
            ->selectRaw('COALESCE(refunds.currency, payments.currency) as currency, SUM(refunds.amount) as total_minor')
            ->groupByRaw('COALESCE(refunds.currency, payments.currency)')
            ->pluck('total_minor', 'currency')
            ->map(fn ($v): int => (int) $v)
            ->all();

        $defaultCurrency = (string) (Company::withoutTenancy()->whereKey($companyId)->value('default_currency') ?? 'EUR');

        return [
            'total_refunds' => $total,
            'successful_refunds' => $successful,
            'pending_refunds' => $pending,
            'failed_refunds' => $failed,
            'currency' => $defaultCurrency,
            'total_amount' => $amountsByCurrency[$defaultCurrency] ?? 0,
            'total_amount_by_currency' => $amountsByCurrency,
            'success_rate' => $total > 0 ? round(($successful / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Récupère les statistiques mensuelles par devise (unités mineures entières).
     */
    public function getMonthlyStats(int $companyId, int $months = 12): array
    {
        $startDate = now()->subMonths($months)->startOfMonth();

        return Refund::withoutTenancy()
            ->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->where('payments.company_id', $companyId)
            ->where('refunds.status', RefundStatus::SUCCESS->value)
            ->where('refunds.created_at', '>=', $startDate)
            ->selectRaw(
                SqlExpression::yearMonth('refunds.created_at').' as month, '
                .'COALESCE(refunds.currency, payments.currency) as currency, '
                .'COUNT(*) as count, SUM(refunds.amount) as total'
            )
            ->groupByRaw(SqlExpression::yearMonth('refunds.created_at').', COALESCE(refunds.currency, payments.currency)')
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
