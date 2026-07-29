<?php

namespace App\Domain\Payout\Services;

use App\Domain\Payout\Models\Payout;
use Illuminate\Support\Str;

class PayoutService
{
    public function createPayout(array $data): Payout
    {
        $data['reference'] = $data['reference'] ?? 'payout_' . Str::random(8);

        return Payout::create($data);
    }

    public function listPayouts(int $companyId)
    {
        return Payout::query()->where('company_id', $companyId)->get();
    }
}
