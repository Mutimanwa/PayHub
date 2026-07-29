<?php

namespace App\Domain\Wallet\Services;

use App\Domain\Wallet\Models\Wallet;

class WalletService
{
    public function createWallet(array $data): Wallet
    {
        return Wallet::create($data);
    }

    public function getWallet(int $companyId)
    {
        return Wallet::query()->where('company_id', $companyId)->first();
    }
}
