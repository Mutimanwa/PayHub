<?php

/**
 * Contrôleur de gestion des remboursements
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Refund\CancelRefundRequest;
use App\Application\Http\Requests\Refund\CreateRefundRequest;
use App\Application\Http\Resources\RefundResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Refund\Models\Refund;
use App\Domain\Refund\Services\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefundController extends Controller
{
    public function __construct(
        private readonly RefundService $refundService
    ) {}

    /**
     * Liste les remboursements d'un paiement
     */
    public function index(int $paymentId): JsonResponse
    {
        $payment = Payment::findOrFail($paymentId);
        $this->authorize('view', $payment);
        $refunds = $this->refundService->getRefundsForPayment($paymentId);

        return response()->json([
            'success' => true,
            'data' => RefundResource::collection($refunds),
        ]);
    }

    /**
     * Crée un nouveau remboursement
     */
    public function store(CreateRefundRequest $request, int $paymentId): JsonResponse
    {
        $payment = Payment::findOrFail($paymentId);
        $this->authorize('refund', $payment);
        $validated = $request->validated();
        $autoProcess = (bool) ($validated['process'] ?? false);
        unset($validated['process']);

        $refund = $this->refundService->createRefund($payment, $validated);

        if ($autoProcess) {
            $refund = $this->refundService->processRefund($refund);
        }

        return response()->json([
            'success' => true,
            'message' => $autoProcess
                ? 'Demande de remboursement créée et transmise au fournisseur.'
                : 'Remboursement créé avec succès.',
            'data' => new RefundResource($refund->load('payment')),
        ], 201);
    }

    /**
     * Affiche les détails d'un remboursement
     */
    public function show(int $paymentId, int $refundId): JsonResponse
    {
        $payment = Payment::findOrFail($paymentId);
        $refund = Refund::where('payment_id', $paymentId)
            ->with('payment')
            ->findOrFail($refundId);
        $this->authorize('view', $refund);

        return response()->json([
            'success' => true,
            'data' => new RefundResource($refund),
        ]);
    }

    /**
     * Traite un remboursement
     */
    public function process(int $paymentId, int $refundId): JsonResponse
    {
        $payment = Payment::findOrFail($paymentId);
        $refund = Refund::where('payment_id', $paymentId)
            ->findOrFail($refundId);
        $this->authorize('process', $refund);

        $refund = $this->refundService->processRefund($refund);

        return response()->json([
            'success' => true,
            'message' => 'Remboursement en cours de traitement.',
            'data' => new RefundResource($refund->load('payment')),
        ]);
    }

    /**
     * Annule un remboursement
     */
    public function cancel(CancelRefundRequest $request, int $paymentId, int $refundId): JsonResponse
    {
        $payment = Payment::findOrFail($paymentId);
        $refund = Refund::where('payment_id', $paymentId)
            ->findOrFail($refundId);
        $this->authorize('cancel', $refund);

        $refund = $this->refundService->cancelRefund($refund);

        return response()->json([
            'success' => true,
            'message' => 'Remboursement annulé avec succès.',
            'data' => new RefundResource($refund->load('payment')),
        ]);
    }

    /**
     * Liste les remboursements d'une entreprise
     */
    public function companyRefunds(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $perPage = $request->input('per_page', 15);
        $refunds = $this->refundService->getRefundsForCompany($companyId, $perPage);

        return response()->json([
            'success' => true,
            'data' => RefundResource::collection($refunds),
            'meta' => [
                'current_page' => $refunds->currentPage(),
                'last_page' => $refunds->lastPage(),
                'per_page' => $refunds->perPage(),
                'total' => $refunds->total(),
            ],
        ]);
    }

    /**
     * Récupère les statistiques de remboursement d'une entreprise
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $stats = $this->refundService->getStatsForCompany($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Récupère les statistiques mensuelles des remboursements
     */
    public function monthlyStats(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $months = $request->input('months', 12);
        $stats = $this->refundService->getMonthlyStats($companyId, $months);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
