<?php

namespace App\Application\Http\Controllers;

use App\Domain\PaymentIntent\Services\PaymentIntentService;
use Illuminate\Http\Request;

class PaymentIntentController extends Controller
{
    public function __construct(private readonly PaymentIntentService $paymentIntentService)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->paymentIntentService->listIntents($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric'],
            'currency' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
        ]);

        $data['company_id'] = $companyId;
        $intent = $this->paymentIntentService->createIntent($data);

        return response()->json(['payment_intent' => $intent], 201);
    }
}
