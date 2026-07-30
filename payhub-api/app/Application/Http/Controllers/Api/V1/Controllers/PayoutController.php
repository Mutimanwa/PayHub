<?php

namespace App\Application\Http\Controllers;

use App\Domain\Payout\Services\PayoutService;
use Illuminate\Http\Request;

class PayoutController extends Controller
{
    public function __construct(private readonly PayoutService $payoutService)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->payoutService->listPayouts($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric'],
            'currency' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'provider_payout_id' => ['nullable', 'string'],
        ]);

        $data['company_id'] = $companyId;
        $payout = $this->payoutService->createPayout($data);

        return response()->json(['payout' => $payout], 201);
    }
}
