<?php

namespace App\Application\Http\Controllers;

use App\Domain\Webhook\Services\WebhookService;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __construct(private readonly WebhookService $webhookService)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->webhookService->listWebhooks($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'provider' => ['required', 'string'],
            'event_type' => ['required', 'string'],
            'payload' => ['nullable', 'array'],
            'status' => ['nullable', 'string'],
        ]);

        $data['company_id'] = $companyId;
        $webhook = $this->webhookService->createWebhook($data);

        return response()->json(['webhook' => $webhook], 201);
    }
}
