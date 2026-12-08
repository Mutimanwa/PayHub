<?php

/**
 * Contrôleur de gestion des retraits
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Payout\CancelPayoutRequest;
use App\Application\Http\Requests\Payout\CreatePayoutRequest;
use App\Application\Http\Resources\PayoutResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payout\Models\Payout;
use App\Domain\Payout\Services\PayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayoutController extends Controller
{
    public function __construct(
        private readonly PayoutService $payoutService
    ) {}

    /**
     * Liste les retraits d'une entreprise
     */
    public function index(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $perPage = $request->input('per_page', 15);

        $payouts = $this->payoutService->getPayoutsForCompany($companyId, $perPage);

        return response()->json([
            'success' => true,
            'data' => PayoutResource::collection($payouts),
            'meta' => [
                'current_page' => $payouts->currentPage(),
                'last_page' => $payouts->lastPage(),
                'per_page' => $payouts->perPage(),
                'total' => $payouts->total(),
            ],
        ]);
    }

    /**
     * Crée un nouveau retrait
     */
    public function store(CreatePayoutRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $payout = $this->payoutService->createPayout($company, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Retrait créé avec succès.',
            'data' => new PayoutResource($payout),
        ], 201);
    }

    /**
     * Affiche les détails d'un retrait
     */
    public function show(int $companyId, int $payoutId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $payout = Payout::where('company_id', $companyId)
            ->findOrFail($payoutId);

        return response()->json([
            'success' => true,
            'data' => new PayoutResource($payout),
        ]);
    }

    /**
     * Traite un retrait
     */
    public function process(int $companyId, int $payoutId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $payout = Payout::where('company_id', $companyId)
            ->findOrFail($payoutId);

        $payout = $this->payoutService->processPayout($payout);

        return response()->json([
            'success' => true,
            'message' => 'Retrait en cours de traitement.',
            'data' => new PayoutResource($payout),
        ]);
    }

    /**
     * Annule un retrait
     */
    public function cancel(CancelPayoutRequest $request, int $companyId, int $payoutId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $payout = Payout::where('company_id', $companyId)
            ->findOrFail($payoutId);

        $payout = $this->payoutService->cancelPayout($payout);

        return response()->json([
            'success' => true,
            'message' => 'Retrait annulé avec succès.',
            'data' => new PayoutResource($payout),
        ]);
    }

    /**
     * Récupère les statistiques des retraits
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $stats = $this->payoutService->getStatsForCompany($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Récupère les statistiques mensuelles des retraits
     */
    public function monthlyStats(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $months = $request->input('months', 12);

        $stats = $this->payoutService->getMonthlyStats($companyId, $months);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
