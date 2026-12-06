<?php

/**
 * Repository pour les paiements
 */

namespace App\Domain\Payment\Repositories;

use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\PaymentStatus;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PaymentRepository
{
    /**
     * Crée un nouveau paiement
     */
    public function create(array $data): Payment
    {
        return Payment::create($data);
    }

    /**
     * Trouve un paiement par son ID
     */
    public function findById(int $id): ?Payment
    {
        return Payment::find($id);
    }

    /**
     * Trouve un paiement par son UUID
     */
    public function findByUuid(string $uuid): ?Payment
    {
        return Payment::where('uuid', $uuid)->first();
    }

    /**
     * Trouve un paiement par sa référence
     */
    public function findByReference(string $reference): ?Payment
    {
        return Payment::where('reference', $reference)->first();
    }

    /**
     * Trouve un paiement par sa clé d'idempotence
     */
    public function findByIdempotencyKey(int $companyId, string $key): ?Payment
    {
        return Payment::withoutTenancy()
            ->where('company_id', $companyId)
            ->where('idempotency_key', $key)
            ->first();
    }

    /**
     * Trouve un paiement par la référence du fournisseur
     */
    public function findByProviderTransactionId(string $transactionId): ?Payment
    {
        return Payment::where('provider_transaction_id', $transactionId)->first();
    }

    /**
     * Liste les paiements d'une entreprise avec pagination
     */
    public function paginateForCompany(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return Payment::forCompany($companyId)
            ->with(['provider', 'paymentMethod', 'items'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Liste les paiements par statut
     */
    public function getByStatus(string $status): Collection
    {
        return Payment::where('status', $status)
            ->with(['company', 'provider'])
            ->get();
    }

    /**
     * Récupère les paiements en attente de traitement
     */
    public function getPendingPayments(): Collection
    {
        return Payment::pending()
            ->where('created_at', '<', now()->subMinutes(5))
            ->get();
    }

    /**
     * Récupère les paiements expirés
     */
    public function getExpiredPayments(): Collection
    {
        return Payment::where('status', PaymentStatus::PENDING->value)
            ->where('expires_at', '<', now())
            ->get();
    }

    /**
     * Met à jour un paiement
     */
    public function update(Payment $payment, array $data): Payment
    {
        $payment->fill($data);
        $payment->save();

        return $payment;
    }

    /**
     * Supprime un paiement
     */
    public function delete(Payment $payment): bool
    {
        return $payment->delete();
    }

    /**
     * Récupère les statistiques d'une entreprise
     */
    public function getStatsForCompany(int $companyId): array
    {
        $total = Payment::forCompany($companyId)->count();
        $successful = Payment::forCompany($companyId)
            ->where('status', PaymentStatus::SUCCESS->value)
            ->count();
        $totalAmount = Payment::forCompany($companyId)
            ->where('status', PaymentStatus::SUCCESS->value)
            ->sum('amount');
        $totalFees = Payment::forCompany($companyId)
            ->where('status', PaymentStatus::SUCCESS->value)
            ->sum('fee');

        return [
            'total_payments' => $total,
            'successful_payments' => $successful,
            'success_rate' => $total > 0 ? round(($successful / $total) * 100, 2) : 0,
            'total_amount' => $totalAmount,
            'total_fees' => $totalFees,
            'net_amount' => $totalAmount - $totalFees,
        ];
    }

    /**
     * Récupère les statistiques par jour
     */
    public function getDailyStats(int $companyId, int $days = 30): array
    {
        $startDate = now()->subDays($days);

        $stats = Payment::forCompany($companyId)
            ->where('created_at', '>=', $startDate)
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        return $stats->toArray();
    }
}
