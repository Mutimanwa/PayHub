<?php

namespace App\Application\Http\Controllers;

use App\Domain\Merchant\Services\CompanyService;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function __construct(private readonly CompanyService $companyService)
    {
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'string', 'max:255'],
            'default_currency' => ['nullable', 'string', 'max:10'],
            'timezone' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string'],
        ]);

        $company = $this->companyService->createCompany($data);

        return response()->json(['company' => $company], 201);
    }

    public function show(int $id)
    {
        $company = $this->companyService->getCompany($id);

        return response()->json(['company' => $company]);
    }
}
