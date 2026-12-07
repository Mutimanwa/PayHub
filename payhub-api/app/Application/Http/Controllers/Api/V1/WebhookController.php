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
use App\Application\Jobs\DeliverMerchantWebhook;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\Provider;
use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Repositories\WebhookRepository;
use App\Domain\Webhook\Services\WebhookService;
use App\Shared\DTO\WebhookEventData;
use App\Shared\Enums\WebhookStatus;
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
        $this->authorize('view', $company);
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
        $this->authorize('view', $company);
        $endpoint = $this->webhookService->createEndpoint($company, $request->validated());

        // Le secret de signature X-PayHub-Signature n'est exposé qu'une seule fois, à la création.
        $data = (new WebhookEndpointResource($endpoint))->resolve();
        $data['secret'] = $endpoint->secret;

        return response()->json([
            'success' => true,
            'message' => 'Endpoint webhook créé avec succès. Conservez le secret : il ne sera plus affiché.',
            'data' => $data,
        ], 201);
    }

    /**
     * Met à jour un endpoint webhook
     */
    public function updateEndpoint(CreateWebhookEndpointRequest $request, int $companyId, int $endpointId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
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
        $this->authorize('view', $company);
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
        $this->authorize('view', $company);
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
        $this->authorize('view', $company);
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
        $this->authorize('view', $company);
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
     * Rejeu manuel d'une livraison webhook (route historique scopée par entreprise).
     */
    public function retryDelivery(int $companyId, int $deliveryId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $delivery = MerchantWebhookDelivery::where('company_id', $companyId)
            ->findOrFail($deliveryId);

        return $this->replayDelivery($delivery);
    }

    /**
     * Rejeu manuel M3 : `POST /api/v1/webhooks/deliveries/{id_or_uuid}/retry`.
     * Accepte l'ID numérique ou l'UUID public (`X-PayHub-Delivery`).
     */
    public function retryDeliveryById(string $deliveryId): JsonResponse
    {
        $query = MerchantWebhookDelivery::query();
        $delivery = ctype_digit($deliveryId)
            ? $query->findOrFail((int) $deliveryId)
            : $query->where('uuid', $deliveryId)->firstOrFail();

        $company = Company::findOrFail((int) $delivery->company_id);
        $this->authorize('view', $company);

        return $this->replayDelivery($delivery);
    }

    private function replayDelivery(MerchantWebhookDelivery $delivery): JsonResponse
    {
        if (! $delivery->canRetry()) {
            return response()->json([
                'success' => false,
                'message' => 'Cette livraison ne peut pas être relancée (déjà livrée ou en cours).',
            ], 422);
        }

        // CAS : deux requêtes de rejeu concurrentes ne déclenchent qu'un seul envoi.
        $claimed = MerchantWebhookDelivery::withoutTenancy()
            ->whereKey((int) $delivery->id)
            ->whereIn('status', ['pending', 'retry', 'failed'])
            ->update([
                'status' => WebhookStatus::PENDING->value,
                'next_retry_at' => now(),
                'error_message' => null,
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cette livraison est déjà en cours de traitement ou livrée.',
            ], 409);
        }

        DeliverMerchantWebhook::dispatch((int) $delivery->id);
        $delivery->refresh();
        $isSync = config('queue.default') === 'sync';

        return response()->json([
            'success' => true,
            'message' => $isSync ? 'Rejeu de livraison exécuté.' : 'Rejeu de livraison mis en file.',
            'data' => new WebhookDeliveryResource($delivery),
        ], $isSync ? 200 : 202);
    }

    // ==================== Provider Webhooks ====================

    /**
     * Reçoit un webhook d'un fournisseur
     */
    public function handleProviderWebhook(ProviderWebhookRequest $request, string $provider): JsonResponse
    {
        $providerModel = $request->attributes->get('payhub_webhook_provider');
        $company = $request->attributes->get('payhub_webhook_company');
        /** @var Payment|null $payment */
        $payment = $request->attributes->get('payhub_webhook_payment');

        if (! $providerModel instanceof Provider || ! $company instanceof Company) {
            return response()->json([
                'success' => false,
                'message' => 'Contexte d\'authentification du webhook manquant.',
            ], 403);
        }

        $rawPayload = (string) $request->attributes->get('payhub_webhook_raw', $request->getContent());

        $decoded = json_decode($rawPayload, true);
        $payload = is_array($decoded) ? $decoded : [];
        $event = (string) ($payload['event'] ?? $payload['type'] ?? '');

        /** @var WebhookEventData|null $normalized */
        $normalized = $request->attributes->get('payhub_webhook_event_data');

        $result = $this->webhookService->ingestProviderWebhook(
            $company,
            $providerModel,
            $payment,
            $event,
            $payload,
            $rawPayload,
            signatureVerified: $request->attributes->get('payhub_webhook_verified') === true,
            normalized: $normalized instanceof WebhookEventData ? $normalized : null,
        );

        $status = (string) $result['webhook']->status;
        $stillQueued = $result['queued'] && in_array($status, ['received', 'processing'], true);

        // 202 dès que le règlement est délégué au worker (< 500 ms côté PSP) ;
        // 200 si déjà traité (doublon acquitté) ou exécuté en ligne (QUEUE_CONNECTION=sync).
        return response()->json([
            'success' => true,
            'message' => $result['duplicate']
                ? 'Webhook déjà reçu (idempotent).'
                : ($stillQueued ? 'Webhook accepté et mis en file de traitement.' : 'Webhook traité avec succès.'),
            'data' => [
                'id' => $result['webhook']->id,
                'duplicate' => $result['duplicate'],
                'status' => $status,
            ],
        ], $stillQueued ? 202 : 200);
    }
}
