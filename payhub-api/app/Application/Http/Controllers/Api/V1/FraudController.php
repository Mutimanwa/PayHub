<?php

/**
 * Contrôleur de gestion de la fraude
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Fraud\CreateFraudRuleRequest;
use App\Application\Http\Requests\Fraud\ReviewFraudAlertRequest;
use App\Application\Http\Resources\FraudAlertResource;
use App\Application\Http\Resources\FraudRuleResource;
use App\Domain\Fraud\Models\FraudAlert;
use App\Domain\Fraud\Models\FraudRule;
use App\Domain\Fraud\Repositories\FraudRepository;
use App\Domain\Fraud\Services\FraudDetectionService;
use App\Domain\Merchant\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FraudController extends Controller
{
    public function __construct(
        private readonly FraudDetectionService $fraudService,
        private readonly FraudRepository $fraudRepository
    ) {}

    // ==================== Règles ====================

    /**
     * Liste les règles de fraude d'une entreprise
     */
    public function indexRules(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rules = $this->fraudRepository->getRulesByCompanyId($companyId);

        return response()->json([
            'success' => true,
            'data' => FraudRuleResource::collection($rules),
        ]);
    }

    /**
     * Crée une règle de fraude
     */
    public function storeRule(CreateFraudRuleRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $data = $request->validated();
        $data['company_id'] = $companyId;
        $data['is_active'] = $data['is_active'] ?? true;

        $rule = $this->fraudRepository->createRule($data);

        return response()->json([
            'success' => true,
            'message' => 'Règle de fraude créée avec succès.',
            'data' => new FraudRuleResource($rule),
        ], 201);
    }

    /**
     * Met à jour une règle de fraude
     */
    public function updateRule(CreateFraudRuleRequest $request, int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rule = FraudRule::where('company_id', $companyId)
            ->findOrFail($ruleId);

        $rule = $this->fraudRepository->updateRule($rule, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Règle de fraude mise à jour avec succès.',
            'data' => new FraudRuleResource($rule),
        ]);
    }

    /**
     * Supprime une règle de fraude
     */
    public function destroyRule(int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rule = FraudRule::where('company_id', $companyId)
            ->findOrFail($ruleId);

        $this->fraudRepository->deleteRule($rule);

        return response()->json([
            'success' => true,
            'message' => 'Règle de fraude supprimée avec succès.',
        ]);
    }

    /**
     * Active une règle de fraude
     */
    public function activateRule(int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rule = FraudRule::where('company_id', $companyId)
            ->findOrFail($ruleId);

        $this->fraudRepository->activateRule($ruleId);

        return response()->json([
            'success' => true,
            'message' => 'Règle de fraude activée avec succès.',
        ]);
    }

    /**
     * Désactive une règle de fraude
     */
    public function deactivateRule(int $companyId, int $ruleId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $rule = FraudRule::where('company_id', $companyId)
            ->findOrFail($ruleId);

        $this->fraudRepository->deactivateRule($ruleId);

        return response()->json([
            'success' => true,
            'message' => 'Règle de fraude désactivée avec succès.',
        ]);
    }

    // ==================== Alertes ====================

    /**
     * Liste les alertes de fraude d'une entreprise
     */
    public function indexAlerts(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $perPage = $request->input('per_page', 15);
        $status = $request->input('status');

        $query = FraudAlert::whereHas('payment', function ($q) use ($companyId) {
            $q->where('company_id', $companyId);
        })->with(['payment', 'rule', 'reviewer']);

        if ($status) {
            $query->where('status', $status);
        }

        $alerts = $query->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => FraudAlertResource::collection($alerts),
            'meta' => [
                'current_page' => $alerts->currentPage(),
                'last_page' => $alerts->lastPage(),
                'per_page' => $alerts->perPage(),
                'total' => $alerts->total(),
            ],
        ]);
    }

    /**
     * Affiche les détails d'une alerte
     */
    public function showAlert(int $companyId, int $alertId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $alert = FraudAlert::whereHas('payment', function ($q) use ($companyId) {
            $q->where('company_id', $companyId);
        })->with(['payment', 'rule', 'reviewer'])
            ->findOrFail($alertId);

        return response()->json([
            'success' => true,
            'data' => new FraudAlertResource($alert),
        ]);
    }

    /**
     * Revient sur une alerte de fraude
     */
    public function reviewAlert(ReviewFraudAlertRequest $request, int $companyId, int $alertId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $alert = FraudAlert::whereHas('payment', function ($q) use ($companyId) {
            $q->where('company_id', $companyId);
        })->findOrFail($alertId);

        $this->fraudService->reviewAlert(
            $alertId,
            $request->user()->id,
            $request->input('status')
        );

        $alert->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Alerte revue avec succès.',
            'data' => new FraudAlertResource($alert->load(['payment', 'rule', 'reviewer'])),
        ]);
    }

    /**
     * Récupère les statistiques de fraude
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $stats = $this->fraudService->getFraudStats($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
