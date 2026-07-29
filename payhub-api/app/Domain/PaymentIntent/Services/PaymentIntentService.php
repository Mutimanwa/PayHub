<?php

namespace App\Domain\PaymentIntent\Services;

use App\Domain\PaymentIntent\Models\PaymentIntent;
use Illuminate\Support\Str;

class PaymentIntentService
{
    public function createIntent(array $data): PaymentIntent
    {
        $data['provider_intent_id'] = $data['provider_intent_id'] ?? 'pi_' . Str::random(8);

        return PaymentIntent::create($data);
    }

    public function listIntents(int $companyId)
    {
        return PaymentIntent::query()->where('company_id', $companyId)->get();
    }
}
