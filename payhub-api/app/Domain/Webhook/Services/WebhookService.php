<?php

/**
 * Service de gestion des webhooks
 * Gère l'envoi et la réception des webhooks
 */

namespace App\Domain\Webhook\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Provider\Models\Provider;
use App\Domain\Refund\Models\Refund;
use App\Domain\Refund\Services\RefundService;
use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Models\ProviderWebhook;
use App\Domain\Webhook\Models\WebhookEvent;
use App\Domain\Webhook\Repositories\WebhookRepository;
use App\Shared\Enums\RefundStatus;
use App\Shared\Enums\WebhookStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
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
     * Ingère un webhook PSP déjà vérifié cryptographiquement, de manière idempotente.
     * UNIQUE(provider_id, external_event_id) empêche tout double traitement en cas de
     * rejeu ou de renvoi concurrent par le fournisseur.
     *
     * @param  array<string, mixed>  $payload
     * @return array{webhook: ProviderWebhook, duplicate: bool}
     */
    public function ingestProviderWebhook(
        Company $company,
        Provider $provider,
        ?Payment $payment,
        string $event,
        array $payload,
        string $rawPayload,
        ?string $externalEventId = null,
        bool $signatureVerified = true
    ): array {
        $externalEventId ??= $this->extractExternalEventId($payload, $rawPayload);
        $normalizedEvent = $this->normalizeProviderEvent($event);

        $webhook = null;
        $duplicate = false;

        try {
            $webhook = ProviderWebhook::withoutTenancy()->create([
                'company_id' => $company->id,
                'provider_id' => $provider->id,
                'payment_id' => $payment?->id,
                'external_event_id' => $externalEventId,
                'event' => $normalizedEvent,
                'payload' => $payload,
                'status' => 'received',
                'signature_verified_at' => $signatureVerified ? now() : null,
                'received_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            /** @var ProviderWebhook $webhook */
            $webhook = ProviderWebhook::withoutTenancy()
                ->where('provider_id', $provider->id)
                ->where('external_event_id', $externalEventId)
                ->firstOrFail();

            if (! $webhook->isFailed()) {
                return ['webhook' => $webhook, 'duplicate' => true];
            }

            // Un événement précédemment en échec peut être retraité lors du renvoi PSP.
            $duplicate = true;
        }

        try {
            app(TenantContext::class)->runForCompany($company, function () use ($webhook): void {
                $this->handleProviderWebhook($webhook);
            });

            $webhook->markAsProcessed();
        } catch (\Throwable $e) {
            Log::error('Erreur lors du traitement du webhook fournisseur', [
                'webhook_id' => $webhook->id,
                'error' => $e->getMessage(),
            ]);

            $webhook->markAsFailed();
            throw $e;
        }

        return ['webhook' => $webhook, 'duplicate' => $duplicate];
    }

    /**
     * Traite un webhook reçu d'un fournisseur (point d'entrée générique).
     */
    public function processProviderWebhook(array $data): ProviderWebhook
    {
        $webhook = $this->webhookRepository->createProviderWebhook($data);

        try {
            $this->handleProviderWebhook($webhook);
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
        // Les événements purement informatifs sans paiement associé sont acquittés sans erreur.
        if ($webhook->payment_id === null) {
            Log::info('Webhook fournisseur sans paiement associé acquitté', [
                'webhook_id' => $webhook->id,
                'event' => $webhook->event,
            ]);

            return;
        }

        $payment = Payment::withoutTenancy()->findOrFail($webhook->payment_id);

        if ($webhook->company_id !== null && (int) $payment->company_id !== (int) $webhook->company_id) {
            throw new \RuntimeException('Incohérence de tenant : le paiement ciblé n\'appartient pas à l\'entreprise du webhook.');
        }

        $payload = $webhook->payload ?? [];

        switch ($webhook->event) {
            case 'payment.succeeded':
                $this->handlePaymentSucceeded($payment, $payload);
                break;
            case 'payment.failed':
                $this->handlePaymentFailed($payment, $payload);
                break;
            case 'payment.refunded':
                $this->handlePaymentRefunded($payment, $payload);
                break;
            default:
                Log::warning('Événement webhook non géré', [
                    'event' => $webhook->event,
                    'webhook_id' => $webhook->id,
                ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractExternalEventId(array $payload, string $rawPayload): string
    {
        $candidates = [
            $payload['event_id'] ?? null,
            $payload['id'] ?? null,
            $payload['data']['id'] ?? null,
            $payload['payload']['event_id'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return substr($candidate, 0, 191);
            }
        }

        // Empreinte déterministe de secours : un rejeu à l'identique du corps brut est dédupliqué.
        return 'sha256:'.hash('sha256', $rawPayload);
    }

    private function normalizeProviderEvent(string $event): string
    {
        return match ($event) {
            'payment_intent.succeeded', 'charge.succeeded', 'checkout.session.completed' => 'payment.succeeded',
            'payment_intent.payment_failed', 'charge.failed' => 'payment.failed',
            'charge.refunded' => 'payment.refunded',
            default => $event,
        };
    }

    /**
     * Gère un paiement réussi
     */
    private function handlePaymentSucceeded(Payment $payment, array $payload): void
    {
        $transactionId = $payload['transaction_id']
            ?? $payload['payload']['transaction_id']
            ?? $payload['data']['object']['payment_intent']
            ?? $payload['data']['object']['id']
            ?? null;

        // Délègue à PaymentEngineService::confirmPayment (verrou lockForUpdate + crédit wallet
        // + écriture partie double atomique + idempotence stricte sur provider_transaction_id).
        app(PaymentEngineService::class)->confirmPayment($payment, [
            'provider_transaction_id' => is_string($transactionId) ? $transactionId : null,
            'reason' => 'Confirmé par webhook fournisseur',
        ]);
    }

    /**
     * Gère un paiement échoué
     */
    private function handlePaymentFailed(Payment $payment, array $payload): void
    {
        $reason = $payload['error_message']
            ?? $payload['payload']['error_message']
            ?? 'Échec du paiement';

        app(PaymentEngineService::class)->failPayment($payment, is_string($reason) ? $reason : 'Échec du paiement');
    }

    /**
     * Gère un paiement remboursé
     */
    private function handlePaymentRefunded(Payment $payment, array $payload): void
    {
        $refundService = app(RefundService::class);

        $providerRefundId = $payload['refund_id']
            ?? $payload['data']['object']['refund_id']
            ?? $payload['data']['object']['id']
            ?? null;

        // 1. Remboursement initié sur PayHub en attente de confirmation PSP → le solder (débite le wallet).
        $inFlight = Refund::withoutTenancy()
            ->where('payment_id', (int) $payment->id)
            ->whereIn('status', [RefundStatus::PENDING->value, RefundStatus::PROCESSING->value])
            ->orderBy('id')
            ->get();

        if ($inFlight->isNotEmpty()) {
            foreach ($inFlight as $refund) {
                $refundService->completeRefund($refund, is_string($providerRefundId) ? $providerRefundId : null);
            }

            return;
        }

        // 2. Remboursement initié directement depuis le dashboard du PSP (aucun Refund local).
        $object = is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [];
        $rawAmount = $payload['amount'] ?? $object['amount'] ?? null;
        $rawCumulative = $payload['amount_refunded'] ?? $object['amount_refunded'] ?? null;

        $alreadyRefunded = (int) $payment->amount - $refundService->getRefundableAmount($payment);

        if (is_int($rawCumulative) || (is_string($rawCumulative) && ctype_digit($rawCumulative))) {
            $deltaMinor = (int) $rawCumulative - $alreadyRefunded;
        } elseif (is_int($rawAmount) || (is_string($rawAmount) && ctype_digit($rawAmount))) {
            $deltaMinor = (int) $rawAmount;
        } else {
            $deltaMinor = $refundService->getRefundableAmount($payment);
        }

        if ($deltaMinor <= 0) {
            return; // Déjà comptabilisé (rejeu idempotent).
        }

        if (! $payment->canBeRefunded()) {
            throw new \InvalidArgumentException('Impossible d\'enregistrer un remboursement sur un paiement non réussi.');
        }

        $refund = $refundService->createRefund($payment, [
            'amount' => min($deltaMinor, $refundService->getRefundableAmount($payment)),
            'reason' => 'Remboursement signalé par webhook fournisseur',
        ]);

        $refundService->completeRefund($refund, is_string($providerRefundId) ? $providerRefundId : null);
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
