<?php

/**
 * Repository pour les webhooks
 */

namespace App\Domain\Webhook\Repositories;

use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Models\ProviderWebhook;
use App\Domain\Webhook\Models\WebhookEvent;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class WebhookRepository
{
    // ==================== Endpoints ====================

    /**
     * Crée un nouvel endpoint
     */
    public function createEndpoint(array $data): MerchantWebhookEndpoint
    {
        return MerchantWebhookEndpoint::create($data);
    }

    /**
     * Trouve un endpoint par son ID
     */
    public function findEndpointById(int $id): ?MerchantWebhookEndpoint
    {
        return MerchantWebhookEndpoint::find($id);
    }

    /**
     * Récupère les endpoints d'une entreprise
     */
    public function getEndpointsByCompany(int $companyId): Collection
    {
        return MerchantWebhookEndpoint::where('company_id', $companyId)
            ->active()
            ->get();
    }

    /**
     * Récupère les endpoints actifs pour un événement
     */
    public function getActiveEndpointsForEvent(int $companyId, string $event, ?string $environment = null): Collection
    {
        return MerchantWebhookEndpoint::withoutTenancy()
            ->where('company_id', $companyId)
            ->active()
            ->get()
            ->filter(static function (MerchantWebhookEndpoint $endpoint) use ($event, $environment): bool {
                if (! $endpoint->supportsEvent($event)) {
                    return false;
                }

                if ($environment === null || empty($endpoint->environment)) {
                    return true;
                }

                $endpointEnv = $endpoint->environment instanceof \BackedEnum
                    ? (string) $endpoint->environment->value
                    : (string) $endpoint->environment;

                return $endpointEnv === $environment;
            })
            ->values();
    }

    /**
     * Met à jour un endpoint
     */
    public function updateEndpoint(MerchantWebhookEndpoint $endpoint, array $data): MerchantWebhookEndpoint
    {
        $endpoint->fill($data);
        $endpoint->save();

        return $endpoint;
    }

    /**
     * Supprime un endpoint
     */
    public function deleteEndpoint(MerchantWebhookEndpoint $endpoint): bool
    {
        return $endpoint->delete();
    }

    // ==================== Livraisons ====================

    /**
     * Crée une nouvelle livraison
     */
    public function createDelivery(array $data): MerchantWebhookDelivery
    {
        return MerchantWebhookDelivery::create($data);
    }

    /**
     * Trouve une livraison par son ID
     */
    public function findDeliveryById(int $id): ?MerchantWebhookDelivery
    {
        return MerchantWebhookDelivery::find($id);
    }

    /**
     * Récupère les livraisons d'une entreprise
     */
    public function getDeliveriesByCompany(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return MerchantWebhookDelivery::where('company_id', $companyId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les livraisons à relancer
     */
    public function getRetryableDeliveries(): Collection
    {
        return MerchantWebhookDelivery::retryable()
            ->orderBy('next_retry_at', 'asc')
            ->limit(100)
            ->get();
    }

    /**
     * Met à jour une livraison
     */
    public function updateDelivery(MerchantWebhookDelivery $delivery, array $data): MerchantWebhookDelivery
    {
        $delivery->fill($data);
        $delivery->save();

        return $delivery;
    }

    // ==================== Provider Webhooks ====================

    /**
     * Crée un webhook fournisseur
     */
    public function createProviderWebhook(array $data): ProviderWebhook
    {
        return ProviderWebhook::create($data);
    }

    /**
     * Trouve un webhook fournisseur par son ID
     */
    public function findProviderWebhookById(int $id): ?ProviderWebhook
    {
        return ProviderWebhook::find($id);
    }

    /**
     * Récupère les webhooks fournisseurs non traités
     */
    public function getPendingProviderWebhooks(): Collection
    {
        return ProviderWebhook::pending()
            ->orderBy('received_at', 'asc')
            ->limit(100)
            ->get();
    }

    /**
     * Met à jour un webhook fournisseur
     */
    public function updateProviderWebhook(ProviderWebhook $webhook, array $data): ProviderWebhook
    {
        $webhook->fill($data);
        $webhook->save();

        return $webhook;
    }

    // ==================== Webhook Events ====================

    /**
     * Crée un événement webhook
     */
    public function createEvent(array $data): WebhookEvent
    {
        return WebhookEvent::create($data);
    }

    /**
     * Récupère les événements en attente
     */
    public function getPendingEvents(): Collection
    {
        return WebhookEvent::pending()
            ->orderBy('created_at', 'asc')
            ->limit(100)
            ->get();
    }

    /**
     * Récupère les événements à relancer
     */
    public function getRetryableEvents(): Collection
    {
        return WebhookEvent::retryable()
            ->orderBy('created_at', 'asc')
            ->limit(100)
            ->get();
    }

    /**
     * Met à jour un événement
     */
    public function updateEvent(WebhookEvent $event, array $data): WebhookEvent
    {
        $event->fill($data);
        $event->save();

        return $event;
    }
}
