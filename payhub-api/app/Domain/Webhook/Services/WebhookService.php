<?php

namespace App\Domain\Webhook\Services;

use App\Domain\Webhook\Models\Webhook;

class WebhookService
{
    public function createWebhook(array $data): Webhook
    {
        return Webhook::create($data);
    }

    public function listWebhooks(int $companyId)
    {
        return Webhook::query()->where('company_id', $companyId)->get();
    }
}
