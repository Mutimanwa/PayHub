<?php

namespace App\Domain\Checkout\Services;

use App\Domain\Checkout\Models\CheckoutSession;
use Illuminate\Support\Str;

class CheckoutSessionService
{
    public function createSession(array $data): CheckoutSession
    {
        $data['token'] = $data['token'] ?? Str::random(32);

        return CheckoutSession::create($data);
    }

    public function getSession(int $companyId)
    {
        return CheckoutSession::query()->where('company_id', $companyId)->latest()->first();
    }
}
