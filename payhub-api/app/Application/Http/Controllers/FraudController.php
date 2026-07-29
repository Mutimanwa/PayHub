<?php

namespace App\Application\Http\Controllers;

use App\Domain\Fraud\Services\FraudService;
use Illuminate\Http\Request;

class FraudController extends Controller
{
    public function __construct(private readonly FraudService $fraudService)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->fraudService->getChecks($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'payment_id' => ['required', 'integer'],
            'risk_score' => ['required', 'numeric'],
            'status' => ['nullable', 'string'],
            'reason' => ['nullable', 'string'],
        ]);

        $data['company_id'] = $companyId;
        $check = $this->fraudService->createCheck($data);

        return response()->json(['fraud_check' => $check], 201);
    }
}
