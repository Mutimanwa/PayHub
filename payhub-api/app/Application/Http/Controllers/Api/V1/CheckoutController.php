<?php

/**
 * Contrôleur de gestion des sessions de checkout
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Resources\CheckoutSessionResource;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Checkout\Services\CheckoutSessionService;
use App\Domain\Merchant\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CheckoutSessionService $CheckoutSessionService
    ) {}

    /**
     * Crée une session de checkout
     */
    public function store(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $session = $this->CheckoutSessionService->createSession($company, $request->all());
        $session->load('payment');

        return response()->json([
            'success' => true,
            'message' => 'Session de paiement créée avec succès.',
            'data' => [
                'session' => (new CheckoutSessionResource($session))->resolve($request),
                'checkout_url' => $session->getCheckoutUrl(),
                'payment_id' => $session->payment_id,
            ],
        ], 201);
    }

    /**
     * Récupère les détails d'une session
     */
    public function show(string $token): JsonResponse
    {
        $validation = $this->CheckoutSessionService->validateSession($token);

        if (! $validation['valid']) {
            return response()->json([
                'success' => false,
                'error' => $validation['error'],
                'status' => $validation['status'] ?? null,
            ], 404);
        }

        /** @var CheckoutSession $session */
        $session = $validation['session'];
        $session->load('payment');

        return response()->json([
            'success' => true,
            'data' => (new CheckoutSessionResource($session))->resolve(request()) + [
                'payment' => [
                    'id' => $session->payment_id,
                    'reference' => $session->payment?->reference,
                ],
            ],
        ]);
    }

    /**
     * Traite une session de checkout
     */
    public function process(string $token): JsonResponse
    {
        $result = $this->CheckoutSessionService->processSession($token);

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'error' => $result['error'],
                'status' => $result['status'] ?? null,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Paiement traité avec succès.',
            'data' => [
                'payment' => [
                    'id' => $result['payment']->id,
                    'reference' => $result['payment']->reference,
                    'status' => $result['payment']->status_label,
                ],
                'redirect_url' => $result['redirect_url'],
            ],
        ]);
    }

    /**
     * Annule une session de checkout
     */
    public function cancel(Request $request, string $token): JsonResponse
    {
        $result = $this->CheckoutSessionService->cancelSession(
            $token,
            $request->input('reason')
        );

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'error' => $result['error'],
                'status' => $result['status'] ?? null,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'data' => [
                'session' => [
                    'id' => $result['session']->id,
                    'status' => $result['session']->status_label,
                ],
                'redirect_url' => $result['redirect_url'],
            ],
        ]);
    }

    /**
     * Liste les sessions de checkout d'une entreprise
     */
    public function index(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $sessions = CheckoutSession::where('company_id', $companyId)
            ->with('payment')
            ->orderBy('created_at', 'desc')
            ->paginate($request->input('per_page', 15));

        return response()->json([
            'success' => true,
            'data' => $sessions->map(function (CheckoutSession $session) use ($request) {
                return (new CheckoutSessionResource($session))->resolve($request) + [
                    'payment_reference' => $session->payment?->reference,
                ];
            }),
            'meta' => [
                'current_page' => $sessions->currentPage(),
                'last_page' => $sessions->lastPage(),
                'per_page' => $sessions->perPage(),
                'total' => $sessions->total(),
            ],
        ]);
    }

    /**
     * Récupère les statistiques de checkout
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $stats = $this->CheckoutSessionService->getStats($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
