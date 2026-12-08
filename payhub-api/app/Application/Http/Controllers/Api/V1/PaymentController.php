<?php

/**
 * Contrôleur de gestion des paiements
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Payment\CancelPaymentRequest;
use App\Application\Http\Requests\Payment\CreatePaymentRequest;
use App\Application\Http\Resources\PaymentResource;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentEngineService $paymentEngineService,
        private readonly TenantContext $tenantContext
    ) {}

    /**
     * Liste les paiements du tenant courant.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Payment::class);

        $companyId = $this->tenantContext->companyId() ?? $request->integer('company_id');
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

        $payments = $this->paymentEngineService->searchPayments($companyId ?: null, $filters, $perPage);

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
     * Crée un nouveau paiement dans le tenant courant, ou rejoue le paiement existant
     * si la clé d'idempotence a déjà été utilisée avec la même charge utile normalisée.
     */
    #[OA\Post(
        path: '/api/v1/payments',
        operationId: 'createPayment',
        summary: 'Créer un paiement (montant entier en unités mineures)',
        tags: ['Payments'],
        parameters: [
            new OA\Parameter(name: 'Idempotency-Key', in: 'header', required: false, schema: new OA\Schema(type: 'string', maxLength: 255), description: 'Même clé + même charge utile → 200 + Idempotent-Replay: true ; charge différente → 409.'),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreatePaymentRequest')),
        responses: [
            new OA\Response(response: 201, description: 'Paiement créé'),
            new OA\Response(response: 200, description: 'Rejeu idempotent (en-tête Idempotent-Replay: true)', headers: [new OA\Header(header: 'Idempotent-Replay', schema: new OA\Schema(type: 'string', example: 'true'))]),
            new OA\Response(response: 409, description: 'Clé d\'idempotence réutilisée avec une autre charge utile'),
            new OA\Response(response: 422, description: 'Validation échouée (flottant refusé, montant < 1…)'),
        ]
    )]
    public function store(CreatePaymentRequest $request): JsonResponse
    {
        $this->authorize('create', Payment::class);

        $result = $this->paymentEngineService->createPaymentResult($request->validated());
        $replayed = $result['replayed'];

        // M3 : initiation réelle auprès du PSP hors transaction SQL, uniquement à la création.
        // Un rejeu idempotent ne génère jamais une seconde session/intention chez le PSP.
        $payment = $replayed
            ? $result['payment']
            : $this->paymentEngineService->processPayment($result['payment']);

        $payment->load(['provider', 'paymentMethod', 'items']);

        return response()->json([
            'success' => true,
            'message' => $replayed ? 'Paiement existant retourné (rejeu idempotent).' : 'Paiement créé avec succès.',
            'data' => new PaymentResource($payment),
        ], $replayed ? 200 : 201, $replayed ? ['Idempotent-Replay' => 'true'] : []);
    }

    /**
     * Affiche les détails d'un paiement
     */
    public function show(int $payment): JsonResponse
    {
        $model = Payment::with(['provider', 'paymentMethod', 'items', 'statusHistories'])
            ->findOrFail($payment);

        $this->authorize('view', $model);

        return response()->json([
            'success' => true,
            'data' => new PaymentResource($model),
        ]);
    }

    /**
     * Affiche le statut d'un paiement
     */
    public function status(int $payment): JsonResponse
    {
        $model = Payment::findOrFail($payment);
        $this->authorize('view', $model);

        $status = $this->paymentEngineService->getPaymentStatus($model);

        return response()->json([
            'success' => true,
            'data' => $status,
        ]);
    }

    /**
     * Annule un paiement
     */
    public function cancel(CancelPaymentRequest $request, int $payment): JsonResponse
    {
        $model = Payment::findOrFail($payment);
        $this->authorize('cancel', $model);

        $model = $this->paymentEngineService->cancelPayment($model, $request->input('reason'));

        return response()->json([
            'success' => true,
            'message' => 'Paiement annulé avec succès.',
            'data' => new PaymentResource($model),
        ]);
    }

    /**
     * Traite un paiement (appel au fournisseur)
     */
    public function process(int $payment): JsonResponse
    {
        $model = Payment::findOrFail($payment);
        $this->authorize('create', Payment::class);
        $this->authorize('view', $model);

        $model = $this->paymentEngineService->processPayment($model);

        return response()->json([
            'success' => true,
            'message' => 'Paiement en cours de traitement.',
            'data' => new PaymentResource($model),
        ]);
    }

    /**
     * Récupère les statistiques de paiement du tenant courant.
     */
    public function stats(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Payment::class);

        $companyId = $this->tenantContext->companyId() ?? $request->integer('company_id');
        $stats = $this->paymentEngineService->getStatsForCompany((int) $companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
