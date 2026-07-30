<?php

namespace App\Application\Http\Controllers;

use App\Domain\Payment\Services\PaymentEngineService;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentEngineService $paymentEngineService)
    {
    }

    public function show(int $id)
    {
        $payment = $this->paymentEngineService->getPayment($id);

        return response()->json(['payment' => $payment]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'provider_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric'],
            'currency' => ['nullable', 'string', 'max:10'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'status' => ['nullable', 'string'],
        ]);

        $payment = $this->paymentEngineService->createPayment($data);

        return response()->json(['payment' => $payment], 201);
    }
}
