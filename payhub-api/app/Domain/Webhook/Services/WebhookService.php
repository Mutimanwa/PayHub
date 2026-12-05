<?php

/**
 * Service de gestion des webhooks
 * Gère l'envoi et la réception des webhooks
 */

namespace App\Domain\Webhook\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Models\ProviderWebhook;
use App\Domain\Webhook\Models\WebhookEvent;
use App\Domain\Webhook\Repositories\WebhookRepository;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\WebhookStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebhookService
{
    public function __construct(
        private readonly WebhookRepository $webhookRepository
    ) {}

    // ==================== Gestion des Endpoints ====================

    /**
     * Crée un endpoint webhook pour une entreprise
     */
    public function createEndpoint(Company $company, array $data): MerchantWebhookEndpoint
    {
        $data['company_id'] = $company->id;
        $data['secret'] = $data['secret'] ?? $this->generateSecret();

        return $this->webhookRepository->createEndpoint($data);
    }

    /**
     * Génère un secret pour le webhook
     */
    private function generateSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Met à jour un endpoint
     */
    public function updateEndpoint(MerchantWebhookEndpoint $endpoint, array $data): MerchantWebhookEndpoint
    {
        return $this->webhookRepository->updateEndpoint($endpoint, $data);
    }

    /**
     * Supprime un endpoint
     */
    public function deleteEndpoint(MerchantWebhookEndpoint $endpoint): bool
    {
        return $this->webhookRepository->deleteEndpoint($endpoint);
    }

    /**
     * Active un endpoint
     */
    public function activateEndpoint(MerchantWebhookEndpoint $endpoint): void
    {
        $endpoint->update(['is_active' => true]);
    }

    /**
     * Désactive un endpoint
     */
    public function deactivateEndpoint(MerchantWebhookEndpoint $endpoint): void
    {
        $endpoint->update(['is_active' => false]);
    }

    // ==================== Envoi de Webhooks ====================

    /**
     * Envoie un événement webhook à tous les endpoints configurés
     */
    public function dispatchEvent(Company $company, string $eventType, array $payload): void
    {
        // Récupérer les endpoints actifs pour cet événement
        $endpoints = $this->webhookRepository->getActiveEndpointsForEvent($company->id, $eventType);

        if ($endpoints->isEmpty()) {
            Log::info('Aucun endpoint webhook configuré pour l\'événement', [
                'company_id' => $company->id,
                'event_type' => $eventType,
            ]);

            return;
        }

        // Créer l'événement webhook
        $webhookEvent = $this->webhookRepository->createEvent([
            'company_id' => $company->id,
            'event_type' => $eventType,
            'payload' => $payload,
            'status' => WebhookStatus::PENDING->value,
            'max_attempts' => config('payhub.webhooks.max_retries', 5),
        ]);

        // Pour chaque endpoint, créer une livraison
        foreach ($endpoints as $endpoint) {
            $this->createDelivery($webhookEvent, $endpoint);
        }

        // Traiter les livraisons immédiatement (ou les mettre en queue)
        $this->processDeliveries($webhookEvent);
    }

    /**
     * Crée une livraison pour un endpoint
     */
    private function createDelivery(WebhookEvent $event, MerchantWebhookEndpoint $endpoint): MerchantWebhookDelivery
    {
        // Générer la signature
        $signature = $endpoint->generateSignature(json_encode($event->payload));

        // Créer la livraison
        $delivery = $this->webhookRepository->createDelivery([
            'company_id' => $event->company_id,
            'payment_id' => $event->payload['payment_id'] ?? null,
            'webhook_event_id' => $event->id,
            'endpoint_id' => $endpoint->id,
            'event' => $event->event_type,
            'payload' => array_merge($event->payload, ['signature' => $signature]),
            'status' => WebhookStatus::PENDING->value,
            'attempts' => 0,
        ]);

        return $delivery;
    }

    /**
     * Traite les livraisons d'un événement
     */
    public function processDeliveries(WebhookEvent $event): void
    {
        $deliveries = MerchantWebhookDelivery::where('webhook_event_id', $event->id)->get();

        foreach ($deliveries as $delivery) {
            $this->sendDelivery($delivery);
        }
    }

    /**
     * Envoie une livraison webhook
     */
    public function sendDelivery(MerchantWebhookDelivery $delivery): void
    {
        try {
            // Récupérer l'endpoint
            $endpoint = $this->webhookRepository->findEndpointById($delivery->endpoint_id);

            if (! $endpoint || ! $endpoint->isActive()) {
                $delivery->markAsFailed('Endpoint inactif ou inexistant');

                return;
            }

            // Préparer la requête
            $payload = $delivery->payload;
            $signature = $payload['signature'] ?? '';

            // Envoyer le webhook
            $response = Http::timeout(config('payhub.webhooks.timeout', 10))
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Webhook-Signature' => $signature,
                    'X-Webhook-Event' => $delivery->event,
                    'X-Webhook-Delivery' => $delivery->id,
                ])
                ->post($endpoint->url, $payload);

            // Traiter la réponse
            if ($response->successful()) {
                $delivery->markAsDelivered($response->status(), $response->body());
            } else {
                $this->handleDeliveryFailure($delivery, $response->status(), $response->body());
            }
        } catch (\Exception $e) {
            $this->handleDeliveryFailure($delivery, null, $e->getMessage());
        }
    }

    /**
     * Gère un échec de livraison
     */
    private function handleDeliveryFailure(MerchantWebhookDelivery $delivery, ?int $statusCode, string $error): void
    {
        $delivery->markAsFailed($error, $statusCode);

        // Vérifier si on doit relancer
        if ($delivery->attempts < 5) {
            $delivery->prepareRetry();
        } else {
            // Marquer comme échec définitif
            $delivery->update(['status' => WebhookStatus::FAILED->value]);
            Log::error('Webhook delivery failed permanently', [
                'delivery_id' => $delivery->id,
                'error' => $error,
            ]);
        }
    }

    /**
     * Relance les livraisons en échec
     */
    public function retryFailedDeliveries(): void
    {
        $deliveries = $this->webhookRepository->getRetryableDeliveries();

        foreach ($deliveries as $delivery) {
            $this->sendDelivery($delivery);
        }
    }

    // ==================== Webhooks Fournisseurs ====================

    /**
     * Traite un webhook reçu d'un fournisseur
     */
    public function processProviderWebhook(array $data): ProviderWebhook
    {
        // Créer le webhook entrant
        $webhook = $this->webhookRepository->createProviderWebhook($data);

        try {
            // Traiter le webhook selon le fournisseur
            $this->handleProviderWebhook($webhook);

            // Marquer comme traité
            $webhook->markAsProcessed();

            return $webhook;
        } catch (\Exception $e) {
            Log::error('Erreur lors du traitement du webhook fournisseur', [
                'webhook_id' => $webhook->id,
                'error' => $e->getMessage(),
            ]);

            $webhook->markAsFailed();
            throw $e;
        }
    }

    /**
     * Traite un webhook fournisseur
     */
    private function handleProviderWebhook(ProviderWebhook $webhook): void
    {
        // Récupérer le paiement associé
        $payment = Payment::find($webhook->payment_id);

        if (! $payment) {
            throw new \InvalidArgumentException('Paiement non trouvé pour ce webhook.');
        }

        // Traiter selon l'événement
        switch ($webhook->event) {
            case 'payment.succeeded':
                $this->handlePaymentSucceeded($payment, $webhook->payload);
                break;
            case 'payment.failed':
                $this->handlePaymentFailed($payment, $webhook->payload);
                break;
            case 'payment.refunded':
                $this->handlePaymentRefunded($payment, $webhook->payload);
                break;
            default:
                Log::warning('Événement webhook non géré', [
                    'event' => $webhook->event,
                    'webhook_id' => $webhook->id,
                ]);
        }
    }

    /**
     * Gère un paiement réussi
     */
    private function handlePaymentSucceeded(Payment $payment, array $payload): void
    {
        // Mettre à jour le statut du paiement
        if ($payment->status->canTransitionTo(PaymentStatus::SUCCESS)) {
            $payment->provider_transaction_id = $payload['transaction_id'] ?? null;
            $payment->transitionTo(PaymentStatus::SUCCESS, 'Confirmé par le fournisseur');
        }

        // Mettre à jour le wallet
        // TODO: Créditer le wallet
    }

    /**
     * Gère un paiement échoué
     */
    private function handlePaymentFailed(Payment $payment, array $payload): void
    {
        if ($payment->status->canTransitionTo(PaymentStatus::FAILED)) {
            $payment->transitionTo(
                PaymentStatus::FAILED,
                $payload['error_message'] ?? 'Échec du paiement'
            );
        }
    }

    /**
     * Gère un paiement remboursé
     */
    private function handlePaymentRefunded(Payment $payment, array $payload): void
    {
        if ($payment->status->canTransitionTo(PaymentStatus::REFUNDED)) {
            $payment->transitionTo(
                PaymentStatus::REFUNDED,
                'Remboursement effectué par le fournisseur'
            );
        }
    }

    // ==================== Utilitaires ====================

    /**
     * Vérifie la signature d'un webhook entrant
     */
    public function verifyProviderWebhookSignature(string $payload, string $signature, string $secret): bool
    {
        $expectedSignature = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expectedSignature, $signature);
    }
}
