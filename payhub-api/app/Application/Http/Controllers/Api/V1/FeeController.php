<?php

/**
 * Contrôleur de gestion des frais
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Domain\Fee\Calculators\FeeCalculator;
use App\Domain\Fee\Models\FeeRule;
use App\Domain\Fee\Repositories\FeeRepository;
use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\FeeType;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FeeController extends Controller
{
    public function __construct(
        private readonly FeeRepository $feeRepository,
        private readonly FeeCalculator $feeCalculator
    ) {}

    /**
     * Calcule les frais pour un montant donné
     */
    public function calculate(Request $request): JsonResponse
    {
        $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'fee_type' => ['nullable', 'string', Rule::in(array_column(FeeType::cases(), 'value'))],
        ]);

        $tenantCompanyId = app(TenantContext::class)->companyId() ?? (int) $request->input('company_id');
        $company = Company::findOrFail($tenantCompanyId);
        $this->authorize('view', $company);
        $provider = null;

        if ($request->has('provider_id')) {
            $provider = Provider::find($request->input('provider_id'));
        }

        $type = $request->input('fee_type', FeeType::TRANSACTION->value);

        $result = $this->feeCalculator->calculateTransactionFee(
            $request->input('amount'),
            $company,
            $provider,
            $type
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Liste les règles de frais d'une entreprise
     */
    public function index(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rules = $this->feeRepository->getByCompanyId($companyId);

        return response()->json([
            'success' => true,
            'data' => $rules,
        ]);
    }

    /**
     * Crée une règle de frais
     */
    public function store(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $validated = $request->validate([
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'fee_type' => ['required', 'string', Rule::in(array_column(FeeType::cases(), 'value'))],
            'percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'fixed_amount' => ['nullable', 'numeric', 'min:0'],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['company_id'] = $companyId;

        $rule = $this->feeRepository->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais créée avec succès.',
            'data' => $rule,
        ], 201);
    }

    /**
     * Met à jour une règle de frais
     */
    public function update(Request $request, int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rule = FeeRule::where('company_id', $companyId)
            ->findOrFail($ruleId);

        $validated = $request->validate([
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'fee_type' => ['nullable', 'string', Rule::in(array_column(FeeType::cases(), 'value'))],
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fixed_amount' => ['nullable', 'numeric', 'min:0'],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $rule = $this->feeRepository->update($rule, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais mise à jour avec succès.',
            'data' => $rule,
        ]);
    }

    /**
     * Supprime une règle de frais
     */
    public function destroy(int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rule = FeeRule::where('company_id', $companyId)
            ->findOrFail($ruleId);

        $this->feeRepository->delete($rule);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais supprimée avec succès.',
        ]);
    }

    /**
     * Active une règle de frais
     */
    public function activate(int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rule = FeeRule::where('company_id', $companyId)
            ->findOrFail($ruleId);

        $this->feeRepository->activate($ruleId);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais activée avec succès.',
        ]);
    }

    /**
     * Désactive une règle de frais
     */
    public function deactivate(int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rule = FeeRule::where('company_id', $companyId)
            ->findOrFail($ruleId);

        $this->feeRepository->deactivate($ruleId);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais désactivée avec succès.',
        ]);
    }

    /**
     * Récupère les règles par défaut
     */
    public function defaultRules(): JsonResponse
    {
        $rules = FeeRule::whereNull('company_id')
            ->whereNull('provider_id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $rules,
        ]);
    }
}
