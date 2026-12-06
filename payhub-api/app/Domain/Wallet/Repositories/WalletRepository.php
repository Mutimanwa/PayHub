<?php

declare(strict_types=1);

/**
 * Repository pour les portefeuilles (montants entiers en unités mineures)
 */

namespace App\Domain\Wallet\Repositories;

use App\Domain\Wallet\Models\Wallet;
use App\Shared\Enums\WalletStatus;
use Illuminate\Support\Collection;

class WalletRepository
{
    public function create(array $data): Wallet
    {
        return Wallet::create($data);
    }

    public function findById(int $id): ?Wallet
    {
        return Wallet::find($id);
    }

    public function findByCompanyAndCurrency(int $companyId, string $currency): ?Wallet
    {
        return Wallet::withoutTenancy()
            ->forCompany($companyId)
            ->byCurrency($currency)
            ->first();
    }

    public function lockByCompanyAndCurrency(int $companyId, string $currency): ?Wallet
    {
        return Wallet::withoutTenancy()
            ->forCompany($companyId)
            ->byCurrency($currency)
            ->lockForUpdate()
            ->first();
    }

    public function getByCompanyId(int $companyId): Collection
    {
        return Wallet::withoutTenancy()
            ->forCompany($companyId)
            ->active()
            ->get();
    }

    public function update(Wallet $wallet, array $data): Wallet
    {
        $wallet->fill($data);
        $wallet->save();

        return $wallet;
    }

    public function delete(Wallet $wallet): bool
    {
        return (bool) $wallet->delete();
    }

    public function freeze(Wallet $wallet): void
    {
        $wallet->update(['status' => WalletStatus::FROZEN->value]);
    }

    public function unfreeze(Wallet $wallet): void
    {
        $wallet->update(['status' => WalletStatus::ACTIVE->value]);
    }

    public function getTotalBalance(int $companyId): int
    {
        return (int) Wallet::withoutTenancy()
            ->forCompany($companyId)
            ->active()
            ->sum('balance');
    }

    public function getLowBalanceWallets(int $threshold): Collection
    {
        return Wallet::withoutTenancy()
            ->active()
            ->where('balance', '<', $threshold)
            ->with('company')
            ->get();
    }
}
