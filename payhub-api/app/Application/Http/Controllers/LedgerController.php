<?php

namespace App\Application\Http\Controllers;

use App\Domain\Ledger\Services\LedgerService;
use Illuminate\Http\Request;

class LedgerController extends Controller
{
    public function __construct(private readonly LedgerService $ledgerService)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->ledgerService->listEntries($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'wallet_id' => ['required', 'integer'],
            'type' => ['required', 'string'],
            'amount' => ['required', 'numeric'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
        ]);

        $data['company_id'] = $companyId;
        $entry = $this->ledgerService->createEntry($data);

        return response()->json(['ledger_entry' => $entry], 201);
    }
}
