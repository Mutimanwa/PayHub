<?php

/**
 * Repository pour les retraits
 */

namespace App\Domain\Payout\Repositories;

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
        $totalAmount = Payout::forCompany($companyId)
            ->where('status', PayoutStatus::COMPLETED->value)
            ->sum('amount');

        return [
            'total_payouts' => $total,
            'completed_payouts' => $completed,
            'pending_payouts' => $pending,
            'failed_payouts' => $failed,
            'total_amount' => $totalAmount,
            'success_rate' => $total > 0 ? round(($completed / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Récupère le montant total des retraits par mois
     */
    public function getMonthlyStats(int $companyId, int $months = 12): array
    {
        $startDate = now()->subMonths($months)->startOfMonth();

        $stats = Payout::forCompany($companyId)
            ->where('status', PayoutStatus::COMPLETED->value)
            ->where('processed_at', '>=', $startDate)
            ->selectRaw(SqlExpression::yearMonth('processed_at').' as month, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('month')
            ->orderBy('month', 'asc')
            ->get();

        return $stats->toArray();
    }
}
