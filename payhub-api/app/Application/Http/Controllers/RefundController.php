<?php

namespace App\Application\Http\Controllers;

use App\Domain\Refund\Services\RefundService;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function __construct(private readonly RefundService $refundService)
    {
    }

    public function index(int $paymentId)
    {
        return response()->json($this->refundService->listRefunds($paymentId));
    }

    public function store(Request $request, int $paymentId)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric'],
            'reason' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'provider_refund_id' => ['nullable', 'string'],
        ]);

        $data['payment_id'] = $paymentId;
        $refund = $this->refundService->createRefund($data);

        return response()->json(['refund' => $refund], 201);
    }
}
