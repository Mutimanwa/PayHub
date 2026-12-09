<?php

/**
 * Contrôleur de gestion des clients
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Resources\CustomerResource;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Services\CustomerService;
use App\Domain\Merchant\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $customerService
    ) {}

    /**
     * Liste les clients d'une entreprise
     */
    public function index(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $perPage = $request->input('per_page', 15);
        $search = $request->input('search');

        if ($search) {
            $customers = Customer::forCompany($companyId)
                ->search($search)
                ->paginate($perPage);
        } else {
            $customers = Customer::forCompany($companyId)
                ->orderBy('created_at', 'desc')
                ->paginate($perPage);
        }

        return response()->json([
            'success' => true,
            'data' => $customers->map(function ($customer) {
                return [
                    'id' => $customer->id,
                    'first_name' => $customer->first_name,
                    'last_name' => $customer->last_name,
                    'full_name' => $customer->full_name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'country' => $customer->country,
                    'city' => $customer->city,
                    'status' => $customer->status,
                    'status_label' => $customer->status_label,
                    'can_pay' => $customer->canPay(),
                    'total_payments' => $customer->total_payments,
                    'total_spent' => (int) $customer->total_spent,
                    'total_spent_by_currency' => $customer->total_spent_by_currency,
                    'created_at' => $customer->created_at?->toIso8601String(),
                ];
            }),
            'meta' => [
                'current_page' => $customers->currentPage(),
                'last_page' => $customers->lastPage(),
                'per_page' => $customers->perPage(),
                'total' => $customers->total(),
            ],
        ]);
    }

    /**
     * Crée un nouveau client
     */
    public function store(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $validated = $request->validate([
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive', 'blocked', 'suspended'])],
            'notes' => ['nullable', 'string'],
            'metadata' => ['nullable', 'array'],
        ]);

        $customer = $this->customerService->createCustomer($company, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Client créé avec succès.',
            'data' => new CustomerResource($customer),
        ], 201);
    }

    /**
     * Affiche les détails d'un client
     */
    public function show(int $companyId, int $customerId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        // Double verrou : le client doit appartenir à l'entreprise de l'URL (404 sinon).
        Customer::where('company_id', $companyId)->findOrFail($customerId);
        $result = $this->customerService->getCustomerWithStats($customerId);

        return response()->json([
            'success' => true,
            'data' => [
                'customer' => $result['customer'],
                'stats' => $result['stats'],
            ],
        ]);
    }

    /**
     * Met à jour un client
     */
    public function update(Request $request, int $companyId, int $customerId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $customer = Customer::where('company_id', $companyId)
            ->findOrFail($customerId);

        $validated = $request->validate([
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive', 'blocked', 'suspended'])],
            'notes' => ['nullable', 'string'],
            'metadata' => ['nullable', 'array'],
        ]);

        $customer = $this->customerService->updateCustomer($customer, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Client mis à jour avec succès.',
            'data' => new CustomerResource($customer),
        ]);
    }

    /**
     * Active un client
     */
    public function activate(int $companyId, int $customerId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $customer = Customer::where('company_id', $companyId)
            ->findOrFail($customerId);

        $customer->activate();

        return response()->json([
            'success' => true,
            'message' => 'Client activé avec succès.',
            'data' => new CustomerResource($customer),
        ]);
    }

    /**
     * Désactive un client
     */
    public function deactivate(int $companyId, int $customerId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $customer = Customer::where('company_id', $companyId)
            ->findOrFail($customerId);

        $customer->deactivate();

        return response()->json([
            'success' => true,
            'message' => 'Client désactivé avec succès.',
            'data' => new CustomerResource($customer),
        ]);
    }

    /**
     * Bloque un client
     */
    public function block(int $companyId, int $customerId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $customer = Customer::where('company_id', $companyId)
            ->findOrFail($customerId);

        $customer->block();

        return response()->json([
            'success' => true,
            'message' => 'Client bloqué avec succès.',
            'data' => new CustomerResource($customer),
        ]);
    }

    /**
     * Récupère les statistiques des clients
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $stats = $this->customerService->getStats($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Récupère les meilleurs clients
     */
    public function top(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $limit = $request->input('limit', 10);

        $customers = $this->customerService->getTopCustomers($companyId, $limit);

        return response()->json([
            'success' => true,
            'data' => $customers,
        ]);
    }
}
