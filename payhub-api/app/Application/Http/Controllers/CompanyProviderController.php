<?php

namespace App\Application\Http\Controllers;

use App\Domain\Provider\Services\CompanyProviderService;
use Illuminate\Http\Request;

class CompanyProviderController extends Controller
{
    public function __construct(private readonly CompanyProviderService $service)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->service->listForCompany($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'provider_id' => ['required', 'integer'],
            'mode' => ['nullable', 'string'],
            'status' => ['nullable', 'string'],
            'priority' => ['nullable', 'integer'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $companyProvider = $this->service->attachProvider($companyId, $data['provider_id'], $data);

        return response()->json(['company_provider' => $companyProvider], 201);
    }
}
