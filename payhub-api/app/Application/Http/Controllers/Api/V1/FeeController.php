<?php

declare(strict_types=1);

/**
 * Contrôleur de gestion des frais (M2 — montants entiers en unités mineures + devise)
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Fee\CreateFeeRuleRequest;
use App\Application\Http\Resources\FeeRuleResource;
use App\Domain\Fee\Models\FeeRule;
use App\Domain\Fee\Repositories\FeeRepository;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Services\FeeCalculationService;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\FeeType;
use App\Shared\Enums\PermissionEnum;
use App\Shared\Rules\MinorAmount;
use App\Shared\Support\Currency;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FeeController extends Controller
{
    public function __construct(
        private readonly FeeRepository $feeRepository,
        private readonly FeeCalculationService $feeCalculationService
    ) {}

    public function calculate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', MinorAmount::positive()],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'fee_type' => ['nullable', 'string', Rule::in(array_column(FeeType::cases(), 'value'))],
            'payment_method' => ['nullable', 'string', 'max:50'],
        ]);

        $tenantCompanyId = app(TenantContext::class)->companyId()
            ?? (isset($validated['company_id']) ? (int) $validated['company_id'] : null);

        abort_if($tenantCompanyId === null, 422, 'Un contexte entreprise est requis pour calculer les frais.');

        $company = Company::findOrFail($tenantCompanyId);
        $this->authorize('view', $company);

        $currency = Currency::normalize((string) ($validated['currency'] ?? $company->default_currency ?? 'EUR'));
        $provider = isset($validated['provider_id']) ? Provider::find((int) $validated['provider_id']) : null;
        $type = (string) ($validated['fee_type'] ?? FeeType::TRANSACTION->value);

        $result = $this->feeCalculationService->calculateTransactionFee(
            (int) $validated['amount'],
            $company,
            $provider,
            $type,
            $currency,
            isset($validated['payment_method']) ? (string) $validated['payment_method'] : null,
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    public function index(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rules = $this->feeRepository->getByCompanyId($companyId);

        return response()->json([
            'success' => true,
            'data' => FeeRuleResource::collection($rules),
        ]);
    }

    public function store(CreateFeeRuleRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('permission', PermissionEnum::CONFIGURE_PROVIDER->value);

        $validated = $request->validated();
        $validated['company_id'] = $companyId;
        $validated['fixed_amount'] = (int) ($validated['fixed_amount'] ?? 0);

        $rule = $this->feeRepository->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais créée avec succès.',
            'data' => new FeeRuleResource($rule),
        ], 201);
    }

    public function update(Request $request, int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('permission', PermissionEnum::CONFIGURE_PROVIDER->value);

        $rule = FeeRule::withoutTenancy()->where('company_id', $companyId)->findOrFail($ruleId);

        $validated = $request->validate([
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'fee_type' => ['nullable', 'string', Rule::in(array_column(FeeType::cases(), 'value'))],
            'currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'fixed_amount' => ['nullable', 'integer', MinorAmount::nonNegative()],
            'min_amount' => ['nullable', 'integer', MinorAmount::nonNegative()],
            'max_amount' => ['nullable', 'integer', MinorAmount::nonNegative()],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if (isset($validated['currency'])) {
            $validated['currency'] = Currency::normalize($validated['currency']);
        }

        $effectiveMin = array_key_exists('min_amount', $validated) ? $validated['min_amount'] : $rule->min_amount;
        $effectiveMax = array_key_exists('max_amount', $validated) ? $validated['max_amount'] : $rule->max_amount;
        if ($effectiveMin !== null && $effectiveMax !== null && (int) $effectiveMax < (int) $effectiveMin) {
            abort(422, 'Le plafond de frais (max_amount) ne peut pas être inférieur au plancher (min_amount).');
        }

        $rule = $this->feeRepository->update($rule, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais mise à jour avec succès.',
            'data' => new FeeRuleResource($rule),
        ]);
    }

    public function destroy(int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('permission', PermissionEnum::CONFIGURE_PROVIDER->value);
        $rule = FeeRule::withoutTenancy()->where('company_id', $companyId)->findOrFail($ruleId);

        $this->feeRepository->delete($rule);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais supprimée avec succès.',
        ]);
    }

    public function activate(int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('permission', PermissionEnum::CONFIGURE_PROVIDER->value);
        FeeRule::withoutTenancy()->where('company_id', $companyId)->findOrFail($ruleId);

        $this->feeRepository->activate($ruleId);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais activée avec succès.',
        ]);
    }

    public function deactivate(int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('permission', PermissionEnum::CONFIGURE_PROVIDER->value);
        FeeRule::withoutTenancy()->where('company_id', $companyId)->findOrFail($ruleId);

        $this->feeRepository->deactivate($ruleId);

        return response()->json([
            'success' => true,
            'message' => 'Règle de frais désactivée avec succès.',
        ]);
    }

    public function defaultRules(): JsonResponse
    {
        $rules = FeeRule::withoutTenancy()
            ->whereNull('company_id')
            ->whereNull('provider_id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => FeeRuleResource::collection($rules),
        ]);
    }
}
