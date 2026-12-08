<?php

/**
 * Repository pour les transactions de portefeuille
 */

namespace App\Domain\Wallet\Repositories;

use App\Domain\Wallet\Models\WalletTransaction;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class WalletTransactionRepository
{
    /**
     * Crée une nouvelle transaction
     */
    public function create(array $data): WalletTransaction
    {
        return WalletTransaction::create($data);
    }

    /**
     * Récupère les transactions d'un portefeuille
     */
    public function getByWalletId(int $walletId, int $perPage = 15): LengthAwarePaginator
    {
        return WalletTransaction::where('wallet_id', $walletId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les transactions d'une entreprise
     */
    public function getByCompanyId(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return WalletTransaction::whereHas('wallet', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les transactions par type
     */
    public function getByType(string $type): Collection
    {
        return WalletTransaction::ofType($type)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Récupère les transactions d'un paiement
     */
    public function getByPaymentId(int $paymentId): Collection
    {
        return WalletTransaction::where('payment_id', $paymentId)
            ->orderBy('created_at', 'asc')
            ->get();
    }

    /**
     * Calcule le total des crédits d'un portefeuille
     */
    public function getTotalCredits(int $walletId): int
    {
        return (int) WalletTransaction::where('wallet_id', $walletId)
            ->credits()
            ->sum('amount');
    }

    /**
     * Calcule le total des débits d'un portefeuille
     */
    public function getTotalDebits(int $walletId): int
    {
        return abs((int) WalletTransaction::where('wallet_id', $walletId)
            ->debits()
            ->sum('amount'));
    }
}
