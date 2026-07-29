<?php

namespace App\Application\Http\Controllers;

use App\Domain\Checkout\Services\CheckoutSessionService;
use Illuminate\Http\Request;

class CheckoutSessionController extends Controller
{
    public function __construct(private readonly CheckoutSessionService $checkoutSessionService)
    {
    }

    public function show(int $companyId)
    {
        return response()->json($this->checkoutSessionService->getSession($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'payment_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric'],
            'currency' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $data['company_id'] = $companyId;
        $session = $this->checkoutSessionService->createSession($data);

        return response()->json(['checkout_session' => $session], 201);
    }
}
