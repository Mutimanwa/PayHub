<?php

namespace App\Application\Http\Controllers;

use App\Domain\Wallet\Services\WalletService;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(private readonly WalletService $walletService)
    {
    }

    public function show(int $companyId)
    {
        return response()->json($this->walletService->getWallet($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'currency' => ['required', 'string', 'max:10'],
            'balance' => ['nullable', 'numeric'],
            'ledger_balance' => ['nullable', 'numeric'],
            'frozen_amount' => ['nullable', 'numeric'],
            'status' => ['nullable', 'string'],
        ]);

        $data['company_id'] = $companyId;
        $wallet = $this->walletService->createWallet($data);

        return response()->json(['wallet' => $wallet], 201);
    }
}
