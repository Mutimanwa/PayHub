<?php

/**
 * Contrôleur de gestion des paiements
 */
namespace App\Application\Http\Controllers\Api\V1\Controllers;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Payment\CancelPaymentRequest;
use App\Application\Http\Requests\Payment\CreatePaymentRequest;
use App\Application\Http\Resources\PaymentResource;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentEngineService $paymentEngineService
    ) {}

    /**
     * Liste les paiements
     */
    public function index(Request $request): JsonResponse
    {
        $companyId = $request->input('company_id');
        $perPage = $request->input('per_page', 15);
        $filters = $request->only([
            'status',
            'reference',
            'external_reference',
            'customer_email',
            'customer_name',
            'amount_min',
            'amount_max',
            'date_from',
            'date_to',
            'provider_id',
        ]);

        $payments = $this->paymentEngineService->searchPayments($companyId, $filters, $perPage);

        return response()->json([
            'success' => true,
            'data' => PaymentResource::collection($payments),
            'meta' => [
                'current_page' => $payments->currentPage(),
                'last_page' => $payments->lastPage(),
                'per_page' => $payments->perPage(),
                'total' => $payments->total(),
            ],
        ]);
    }

    /**
     * Crée un nouveau paiement
     */
    public function store(CreatePaymentRequest $request): JsonResponse
    {
        $payment = $this->paymentEngineService->createPayment($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Paiement créé avec succès.',
            'data' => new PaymentResource($payment->load(['provider', 'paymentMethod', 'items'])),
        ], 201);
    }

    /**
     * Affiche les détails d'un paiement
     */
    public function show(int $id): JsonResponse
    {
        $payment = Payment::with(['provider', 'paymentMethod', 'items', 'statusHistories'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => new PaymentResource($payment),
        ]);
    }

    /**
     * Affiche le statut d'un paiement
     */
    public function status(int $id): JsonResponse
    {
        $payment = Payment::findOrFail($id);
        $status = $this->paymentEngineService->getPaymentStatus($payment);

        return response()->json([
            'success' => true,
            'data' => $status,
        ]);
    }

    /**
     * Annule un paiement
     */
    public function cancel(CancelPaymentRequest $request, int $id): JsonResponse
    {
        $payment = Payment::findOrFail($id);
        $payment = $this->paymentEngineService->cancelPayment($payment, $request->input('reason'));

        return response()->json([
            'success' => true,
            'message' => 'Paiement annulé avec succès.',
            'data' => new PaymentResource($payment),
        ]);
    }

    /**
     * Traite un paiement (appel au fournisseur)
     */
    public function process(int $id): JsonResponse
    {
        $payment = Payment::findOrFail($id);
        $payment = $this->paymentEngineService->processPayment($payment);

        return response()->json([
            'success' => true,
            'message' => 'Paiement en cours de traitement.',
            'data' => new PaymentResource($payment),
        ]);
    }

    /**
     * Récupère les statistiques de paiement
     */
    public function stats(Request $request): JsonResponse
    {
        $companyId = $request->input('company_id');
        $stats = $this->paymentEngineService->paymentRepository->getStatsForCompany($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}