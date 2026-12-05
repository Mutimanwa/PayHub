<?php

/**
 * Repository pour les portefeuilles
 */

namespace App\Domain\Wallet\Repositories;

use App\Domain\Wallet\Models\Wallet;
use App\Shared\Enums\WalletStatus;
use Illuminate\Support\Collection;

class WalletRepository
{
    /**
     * Crée un nouveau portefeuille
     */
    public function create(array $data): Wallet
    {
        return Wallet::create($data);
    }

    /**
     * Trouve un portefeuille par son ID
     */
    public function findById(int $id): ?Wallet
    {
        return Wallet::find($id);
    }

    /**
     * Trouve un portefeuille par entreprise et devise
     */
    public function findByCompanyAndCurrency(int $companyId, string $currency): ?Wallet
    {
        return Wallet::forCompany($companyId)
            ->byCurrency($currency)
            ->first();
    }

    /**
     * Récupère les portefeuilles d'une entreprise
     */
    public function getByCompanyId(int $companyId): Collection
    {
        return Wallet::forCompany($companyId)
            ->active()
            ->get();
    }

    /**
     * Met à jour un portefeuille
     */
    public function update(Wallet $wallet, array $data): Wallet
    {
        $wallet->fill($data);
        $wallet->save();

        return $wallet;
    }

    /**
     * Supprime un portefeuille
     */
    public function delete(Wallet $wallet): bool
    {
        return $wallet->delete();
    }

    /**
     * Gèle un portefeuille
     */
    public function freeze(Wallet $wallet): void
    {
        $wallet->update(['status' => WalletStatus::FROZEN->value]);
    }

    /**
     * Dégèle un portefeuille
     */
    public function unfreeze(Wallet $wallet): void
    {
        $wallet->update(['status' => WalletStatus::ACTIVE->value]);
    }

    /**
     * Récupère le solde total d'une entreprise
     */
    public function getTotalBalance(int $companyId): float
    {
        return Wallet::forCompany($companyId)
            ->active()
            ->sum('balance');
    }

    /**
     * Récupère les portefeuilles avec solde bas
     */
    public function getLowBalanceWallets(float $threshold): Collection
    {
        return Wallet::active()
            ->where('balance', '<', $threshold)
            ->with('company')
            ->get();
    }
}
