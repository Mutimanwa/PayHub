<?php

/**
 * Repository pour les remboursements
 */

namespace App\Domain\Refund\Repositories;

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
        $total = Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->count();

        $successful = Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->where('status', RefundStatus::SUCCESS->value)->count();

        $pending = Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->whereIn('status', [RefundStatus::PENDING->value, RefundStatus::PROCESSING->value])->count();

        $failed = Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->where('status', RefundStatus::FAILED->value)->count();

        $totalAmount = Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->where('status', RefundStatus::SUCCESS->value)->sum('amount');

        return [
            'total_refunds' => $total,
            'successful_refunds' => $successful,
            'pending_refunds' => $pending,
            'failed_refunds' => $failed,
            'total_amount' => $totalAmount,
            'success_rate' => $total > 0 ? round(($successful / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Récupère les statistiques mensuelles
     */
    public function getMonthlyStats(int $companyId, int $months = 12): array
    {
        $startDate = now()->subMonths($months)->startOfMonth();

        $stats = Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->where('status', RefundStatus::SUCCESS->value)
            ->where('created_at', '>=', $startDate)
            ->selectRaw(SqlExpression::yearMonth('created_at').' as month, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('month')
            ->orderBy('month', 'asc')
            ->get();

        return $stats->toArray();
    }
}
