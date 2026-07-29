<?php

namespace App\Domain\Refund\Services;

use App\Domain\Refund\Models\Refund;
use Illuminate\Support\Str;

class RefundService
{
    public function createRefund(array $data): Refund
    {
        $data['reference'] = $data['reference'] ?? 'refund_' . Str::random(8);

        return Refund::create($data);
    }

    public function listRefunds(int $paymentId)
    {
        return Refund::query()->where('payment_id', $paymentId)->get();
    }
}
