<?php

/**
 * Contrôleur de gestion des webhooks
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Webhook\CreateWebhookEndpointRequest;
use App\Application\Http\Requests\Webhook\ProviderWebhookRequest;
use App\Application\Http\Resources\WebhookDeliveryResource;
use App\Application\Http\Resources\WebhookEndpointResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Repositories\WebhookRepository;
use App\Domain\Webhook\Services\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __construct(
        private readonly WebhookService $webhookService,
        private readonly WebhookRepository $webhookRepository
    ) {}

    // ==================== Endpoints ====================

    /**
     * Liste les endpoints webhook d'une entreprise
     */
    public function indexEndpoints(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $endpoints = $this->webhookRepository->getEndpointsByCompany($companyId);

        return response()->json([
            'success' => true,
            'data' => WebhookEndpointResource::collection($endpoints),
        ]);
    }

    /**
     * Crée un endpoint webhook
     */
    public function storeEndpoint(CreateWebhookEndpointRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $endpoint = $this->webhookService->createEndpoint($company, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Endpoint webhook créé avec succès.',
            'data' => new WebhookEndpointResource($endpoint),
        ], 201);
    }

    /**
     * Met à jour un endpoint webhook
     */
    public function updateEndpoint(CreateWebhookEndpointRequest $request, int $companyId, int $endpointId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $endpoint = MerchantWebhookEndpoint::where('company_id', $companyId)
            ->findOrFail($endpointId);

        $endpoint = $this->webhookService->updateEndpoint($endpoint, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Endpoint webhook mis à jour avec succès.',
            'data' => new WebhookEndpointResource($endpoint),
        ]);
    }

    /**
     * Supprime un endpoint webhook
     */
    public function destroyEndpoint(int $companyId, int $endpointId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $endpoint = MerchantWebhookEndpoint::where('company_id', $companyId)
            ->findOrFail($endpointId);

        $this->webhookService->deleteEndpoint($endpoint);

        return response()->json([
            'success' => true,
            'message' => 'Endpoint webhook supprimé avec succès.',
        ]);
    }

    /**
     * Active un endpoint webhook
     */
    public function activateEndpoint(int $companyId, int $endpointId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $endpoint = MerchantWebhookEndpoint::where('company_id', $companyId)
            ->findOrFail($endpointId);

        $this->webhookService->activateEndpoint($endpoint);

        return response()->json([
            'success' => true,
            'message' => 'Endpoint webhook activé avec succès.',
        ]);
    }

    /**
     * Désactive un endpoint webhook
     */
    public function deactivateEndpoint(int $companyId, int $endpointId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $endpoint = MerchantWebhookEndpoint::where('company_id', $companyId)
            ->findOrFail($endpointId);

        $this->webhookService->deactivateEndpoint($endpoint);

        return response()->json([
            'success' => true,
            'message' => 'Endpoint webhook désactivé avec succès.',
        ]);
    }

    // ==================== Livraisons ====================

    /**
     * Liste les livraisons webhook d'une entreprise
     */
    public function indexDeliveries(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $perPage = $request->input('per_page', 15);

        $deliveries = $this->webhookRepository->getDeliveriesByCompany($companyId, $perPage);

        return response()->json([
            'success' => true,
            'data' => WebhookDeliveryResource::collection($deliveries),
            'meta' => [
                'current_page' => $deliveries->currentPage(),
                'last_page' => $deliveries->lastPage(),
                'per_page' => $deliveries->perPage(),
                'total' => $deliveries->total(),
            ],
        ]);
    }

    /**
     * Relance une livraison webhook
     */
    public function retryDelivery(int $companyId, int $deliveryId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $delivery = MerchantWebhookDelivery::where('company_id', $companyId)
            ->findOrFail($deliveryId);

        if (! $delivery->canRetry()) {
            return response()->json([
                'success' => false,
                'message' => 'Cette livraison ne peut pas être relancée.',
            ], 422);
        }

        $delivery->prepareRetry();
        $this->webhookService->sendDelivery($delivery);

        return response()->json([
            'success' => true,
            'message' => 'Livraison relancée avec succès.',
            'data' => new WebhookDeliveryResource($delivery),
        ]);
    }

    // ==================== Provider Webhooks ====================

    /**
     * Reçoit un webhook d'un fournisseur
     */
    public function handleProviderWebhook(ProviderWebhookRequest $request, string $providerSlug): JsonResponse
    {
        try {
            // Vérifier la signature si fournie
            if ($request->has('signature')) {
                // TODO: Vérifier la signature selon le fournisseur
            }

            $webhook = $this->webhookService->processProviderWebhook([
                'provider_id' => $request->input('provider_id'),
                'payment_id' => $request->input('payment_id'),
                'event' => $request->input('event'),
                'payload' => $request->input('payload'),
                'received_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Webhook traité avec succès.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du traitement du webhook.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
