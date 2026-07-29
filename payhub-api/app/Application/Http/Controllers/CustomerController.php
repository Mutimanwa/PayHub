<?php

namespace App\Application\Http\Controllers;

use App\Domain\Customer\Services\CustomerService;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function __construct(private readonly CustomerService $customerService)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->customerService->listCustomers($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string'],
        ]);

        $data['company_id'] = $companyId;
        $customer = $this->customerService->createCustomer($data);

        return response()->json(['customer' => $customer], 201);
    }
}
