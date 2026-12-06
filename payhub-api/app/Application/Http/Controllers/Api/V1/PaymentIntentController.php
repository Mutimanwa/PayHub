<?php

/**
 * Contrôleur de gestion des intentions de paiement
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Domain\Merchant\Models\Company;
use App\Domain\PaymentIntent\Models\PaymentIntent;
use App\Domain\PaymentIntent\Services\PaymentIntentService;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentIntentController extends Controller
{
    public function __construct(
        private readonly PaymentIntentService $paymentIntentService
    ) {}

    /**
     * Liste les intentions de paiement d'une entreprise
     */
    public function index(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $perPage = $request->input('per_page', 15);

        $intents = PaymentIntent::forCompany($companyId)
            ->with(['provider', 'payment'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $intents->map(function ($intent) {
                return [
                    'id' => $intent->id,
                    'uuid' => $intent->uuid,
                    'amount' => $intent->amount,
                    'currency' => $intent->currency,
                    'status' => $intent->status_label,
                    'is_valid' => $intent->isValid(),
                    'provider' => $intent->provider?->name,
                    'payment_reference' => $intent->payment?->reference,
                    'created_at' => $intent->created_at,
                    'expires_at' => $intent->expires_at,
                ];
            }),
            'meta' => [
                'current_page' => $intents->currentPage(),
                'last_page' => $intents->lastPage(),
                'per_page' => $intents->perPage(),
                'total' => $intents->total(),
            ],
        ]);
    }

    /**
     * Crée une intention de paiement
     */
    public function store(Request $request): JsonResponse
    {
        $companyId = app(TenantContext::class)->companyId() ?? (int) $request->input('company_id');
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $intent = $this->paymentIntentService->createIntent($company, $request->all());

        return response()->json([
            'success' => true,
            'message' => 'Intention de paiement créée avec succès.',
            'data' => [
                'intent' => [
                    'id' => $intent->id,
                    'uuid' => $intent->uuid,
                    'amount' => $intent->amount,
                    'currency' => $intent->currency,
                    'status' => $intent->status_label,
                    'expires_at' => $intent->expires_at,
                ],
                'client_secret' => $intent->client_secret,
            ],
        ], 201);
    }

    /**
     * Affiche les détails d'une intention
     */
    public function show(string $uuid): JsonResponse
    {
        $companyId = app(TenantContext::class)->companyId();
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $intent = PaymentIntent::where('company_id', $companyId)
            ->where('uuid', $uuid)
            ->with(['provider', 'payment'])
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $intent->id,
                'uuid' => $intent->uuid,
                'amount' => $intent->amount,
                'currency' => $intent->currency,
                'status' => $intent->status_label,
                'is_valid' => $intent->isValid(),
                'payment_method_types' => $intent->payment_method_types,
                'provider' => $intent->provider?->name,
                'payment' => $intent->payment ? [
                    'id' => $intent->payment->id,
                    'reference' => $intent->payment->reference,
                    'status' => $intent->payment->status_label,
                ] : null,
                'metadata' => $intent->metadata,
                'created_at' => $intent->created_at,
                'expires_at' => $intent->expires_at,
                'confirmed_at' => $intent->confirmed_at,
            ],
        ]);
    }

    /**
     * Confirme une intention de paiement
     */
    public function confirm(Request $request, string $uuid): JsonResponse
    {
        // Fait échouer en 404 avant toute validation si l'intention appartient à un autre tenant.
        PaymentIntent::where('uuid', $uuid)->firstOrFail();
        $company = Company::findOrFail(app(TenantContext::class)->companyId());
        $this->authorize('view', $company);

        $request->validate([
            'client_secret' => ['required', 'string'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
        ]);

        $result = $this->paymentIntentService->confirmIntent(
            $uuid,
            $request->input('client_secret'),
            $request->except(['client_secret'])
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
            'message' => 'Intention de paiement confirmée avec succès.',
            'data' => [
                'intent' => [
                    'uuid' => $result['intent']->uuid,
                    'status' => $result['intent']->status_label,
                ],
                'payment' => [
                    'id' => $result['payment']->id,
                    'reference' => $result['payment']->reference,
                    'status' => $result['payment']->status_label,
                ],
            ],
        ]);
    }

    /**
     * Annule une intention de paiement
     */
    public function cancel(Request $request, string $uuid): JsonResponse
    {
        PaymentIntent::where('uuid', $uuid)->firstOrFail();
        $company = Company::findOrFail(app(TenantContext::class)->companyId());
        $this->authorize('view', $company);

        $request->validate([
            'client_secret' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->paymentIntentService->cancelIntent(
            $uuid,
            $request->input('client_secret'),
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
                'uuid' => $result['intent']->uuid,
                'status' => $result['intent']->status_label,
            ],
        ]);
    }

    /**
     * Récupère les statistiques des intentions de paiement
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $stats = $this->paymentIntentService->getStats($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
