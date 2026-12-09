<?php

declare(strict_types=1);

/**
 * Service de gestion des webhooks entrants (PSP → PayHub) et sortants (PayHub → marchand).
 *
 * M3 :
 * - Entrant : persistance atomique dédupliquée (`UNIQUE(provider_id, external_event_id)`),
 *   puis traitement par `ProcessProviderWebhook` (synchrone uniquement sur `QUEUE_CONNECTION=sync`).
 * - Sortant : enveloppe immuable `{id, event, created_at, environment, data}`, une ligne
 *   `merchant_webhook_deliveries` par endpoint abonné, livraison par `DeliverMerchantWebhook`.
 */

namespace App\Domain\Webhook\Services;

use App\Application\Jobs\DeliverMerchantWebhook;
use App\Application\Jobs\ProcessProviderWebhook;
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
use App\Shared\DTO\WebhookEventData;
use App\Shared\Enums\RefundStatus;
use App\Shared\Enums\WebhookStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class WebhookService
{
    public function __construct(
        private readonly WebhookRepository $webhookRepository,
        private readonly TenantContext $tenantContext,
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

    private function generateSecret(): string
    {
        return 'whsec_'.bin2hex(random_bytes(24));
    }

    public function updateEndpoint(MerchantWebhookEndpoint $endpoint, array $data): MerchantWebhookEndpoint
    {
        return $this->webhookRepository->updateEndpoint($endpoint, $data);
    }

    public function deleteEndpoint(MerchantWebhookEndpoint $endpoint): bool
    {
        return (bool) $this->webhookRepository->deleteEndpoint($endpoint);
    }

    public function activateEndpoint(MerchantWebhookEndpoint $endpoint): void
    {
        $endpoint->update(['is_active' => true]);
    }

    public function deactivateEndpoint(MerchantWebhookEndpoint $endpoint): void
    {
        $endpoint->update(['is_active' => false]);
    }

    // ==================== Envoi de Webhooks Sortants ====================

    /**
     * Envoie un événement métier à tous les endpoints actifs et abonnés de l'entreprise.
     * L'enveloppe est immuable et partagée par tous les endpoints d'un même événement.
     *
     * @param  array<string, mixed>  $data
     * @return list<int> Identifiants internes des livraisons créées.
     */
    public function dispatchEvent(
        Company $company,
        string $eventType,
        array $data,
        ?int $paymentId = null,
        ?string $environment = null,
    ): array {
        $paymentId ??= is_numeric($data['payment_id'] ?? null) ? (int) $data['payment_id'] : null;

        $endpoints = $this->webhookRepository->getActiveEndpointsForEvent((int) $company->id, $eventType, $environment);

        if ($endpoints->isEmpty()) {
            return [];
        }

        $envelope = [
            'id' => 'evt_'.(string) Str::ulid(),
            'event' => $eventType,
            'created_at' => now()->toIso8601String(),
            'environment' => $environment ?? 'sandbox',
            'data' => $data,
        ];

        if ($paymentId !== null) {
            $envelope['payment_id'] = $paymentId;
        }

        /** @var WebhookEvent $webhookEvent */
        $webhookEvent = WebhookEvent::withoutTenancy()->create([
            'company_id' => (int) $company->id,
            'event_type' => $eventType,
            'payload' => $envelope,
            'status' => WebhookStatus::PENDING->value,
            'attempts' => 0,
            'max_attempts' => MerchantWebhookDelivery::maxAttempts(),
        ]);

        $deliveryIds = [];

        foreach ($endpoints as $endpoint) {
            /** @var MerchantWebhookDelivery $delivery */
            $delivery = MerchantWebhookDelivery::withoutTenancy()->create([
                'company_id' => (int) $company->id,
                'payment_id' => $paymentId,
                'webhook_event_id' => (int) $webhookEvent->id,
                'endpoint_id' => (int) $endpoint->id,
                'event' => $eventType,
                'payload' => $envelope,
                'status' => WebhookStatus::PENDING->value,
                'attempts' => 0,
                'next_retry_at' => now(),
            ]);

            $deliveryIds[] = (int) $delivery->id;
            DeliverMerchantWebhook::dispatch((int) $delivery->id);
        }

        return $deliveryIds;
    }

    /**
     * Planifie la livraison de toutes les livraisons en attente d'un événement.
     */
    public function processDeliveries(WebhookEvent $event): void
    {
        $deliveries = MerchantWebhookDelivery::withoutTenancy()
            ->where('webhook_event_id', (int) $event->id)
            ->whereIn('status', [WebhookStatus::PENDING->value, WebhookStatus::RETRY->value])
            ->get();

        foreach ($deliveries as $delivery) {
            DeliverMerchantWebhook::dispatch((int) $delivery->id);
        }
    }

    /**
     * Délègue l'envoi effectif au job `DeliverMerchantWebhook` (exécuté en ligne si `sync`).
     */
    public function sendDelivery(MerchantWebhookDelivery $delivery): void
    {
        DeliverMerchantWebhook::dispatch((int) $delivery->id);
    }

    /**
     * Replanifie les livraisons arrivées à maturité (filet de sécurité du scheduler).
     *
     * @return int Nombre de livraisons remises en file.
     */
    public function retryFailedDeliveries(): int
    {
        $deliveries = MerchantWebhookDelivery::withoutTenancy()
            ->retryable()
            ->orderBy('next_retry_at')
            ->limit(100)
            ->get();

        foreach ($deliveries as $delivery) {
            DeliverMerchantWebhook::dispatch((int) $delivery->id);
        }

        return $deliveries->count();
    }

    // ==================== Webhooks Fournisseurs (Entrants) ====================

    /**
     * Ingère un webhook PSP déjà vérifié cryptographiquement, de manière idempotente.
     * Ne fait AUCUNE écriture métier/wallet dans la requête HTTP : la ligne `received`
     * est persistée puis `ProcessProviderWebhook` est dispatché après commit.
     *
     * @param  array<string, mixed>  $payload
     * @return array{webhook: ProviderWebhook, duplicate: bool, queued: bool}
     */
    public function ingestProviderWebhook(
        Company $company,
        Provider $provider,
        ?Payment $payment,
        string $event,
        array $payload,
        string $rawPayload,
        ?string $externalEventId = null,
        bool $signatureVerified = true,
        ?WebhookEventData $normalized = null,
    ): array {
        $normalized ??= WebhookEventData::fromGenericPayload($rawPayload, $payload, $event);
        $externalEventId = substr($externalEventId ?? $normalized->eventId, 0, 191);
        $normalizedEvent = WebhookEventData::normalizeType($event !== '' ? $event : $normalized->type);

        // Enrichit la charge persistée avec les champs normalisés par le driver PSP
        // (utile pour Stripe où transaction_id / montant / refund_id sont imbriqués).
        if ($normalized->providerTransactionId !== null && ! isset($payload['transaction_id'])) {
            $payload['transaction_id'] = $normalized->providerTransactionId;
        }
        if ($normalized->amount !== null && ! isset($payload['amount'])) {
            $payload['amount'] = $normalized->amount;
        }
        if ($normalized->amountRefunded !== null && ! isset($payload['amount_refunded'])) {
            $payload['amount_refunded'] = $normalized->amountRefunded;
        }
        if ($normalized->currency !== null && ! isset($payload['currency'])) {
            $payload['currency'] = $normalized->currency;
        }
        if ($normalized->failureReason !== null && ! isset($payload['error_message'])) {
            $payload['error_message'] = $normalized->failureReason;
        }
        if ($normalized->providerRefundId !== null && ! isset($payload['refund_id'])) {
            $payload['refund_id'] = $normalized->providerRefundId;
        }

        $duplicate = false;
        $webhook = null;

        try {
            $webhook = ProviderWebhook::withoutTenancy()->create([
                'company_id' => (int) $company->id,
                'provider_id' => (int) $provider->id,
                'payment_id' => $payment !== null ? (int) $payment->id : $normalized->paymentId,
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
                ->where('provider_id', (int) $provider->id)
                ->where('external_event_id', $externalEventId)
                ->firstOrFail();

            if ((int) $webhook->company_id !== (int) $company->id) {
                throw new ConflictHttpException('Conflit d\'identifiant d\'événement fournisseur pour un autre marchand.');
            }

            if (! $webhook->isFailed()) {
                return [
                    'webhook' => $webhook,
                    'duplicate' => true,
                    'queued' => ! $this->isSyncQueue(),
                ];
            }

            // Un événement précédemment en échec est remis en file lors du renvoi PSP.
            $webhook->update(['status' => 'received', 'processed_at' => null]);
            $duplicate = true;
        }

        ProcessProviderWebhook::dispatch((int) $webhook->id);

        return [
            'webhook' => $webhook->fresh() ?? $webhook,
            'duplicate' => $duplicate,
            'queued' => ! $this->isSyncQueue(),
        ];
    }

    /**
     * Point d'entrée synchrone de compatibilité (services internes / tests M1–M2).
     * Déduplique sur `(provider_id, external_event_id)` lorsqu'un ID externe est fourni.
     */
    public function processProviderWebhook(array $data): ProviderWebhook
    {
        $externalEventId = $data['external_event_id'] ?? null;
        if (is_string($externalEventId) && $externalEventId !== '' && ! empty($data['provider_id'])) {
            $existing = ProviderWebhook::withoutTenancy()
                ->where('provider_id', (int) $data['provider_id'])
                ->where('external_event_id', $externalEventId)
                ->first();

            if ($existing !== null) {
                if (! $existing->isFailed()) {
                    return $existing;
                }

                $existing->update(['status' => 'received', 'processed_at' => null]);

                $webhook = $existing;
            }
        }

        if (! isset($webhook)) {
            $webhook = $this->webhookRepository->createProviderWebhook($data);
        }

        try {
            $companyId = $webhook->company_id !== null
                ? (int) $webhook->company_id
                : ($webhook->payment_id !== null ? (int) Payment::withoutTenancy()->whereKey((int) $webhook->payment_id)->value('company_id') : null);

            if ($companyId !== null && $companyId > 0) {
                $company = Company::withoutTenancy()->findOrFail($companyId);
                try {
                    $this->tenantContext->runForCompany($company, fn () => $this->handleStoredWebhook($webhook));
                } finally {
                    $this->tenantContext->clear();
                }
            } else {
                $this->handleStoredWebhook($webhook);
            }

            $webhook->markAsProcessed();

            return $webhook;
        } catch (\Throwable $e) {
            Log::error('Erreur lors du traitement synchrone du webhook fournisseur', [
                'webhook_id' => $webhook->id,
                'error' => $e->getMessage(),
            ]);

            $webhook->markAsFailed($e->getMessage());

            throw $e;
        }
    }

    /**
     * Applique la machine à états + règlement wallet/ledger pour un webhook persisté.
     * Appelé exclusivement par `ProcessProviderWebhook` (ou `processProviderWebhook` en interne).
     */
    public function handleStoredWebhook(ProviderWebhook $webhook): void
    {
        if ($webhook->payment_id === null) {
            Log::info('Webhook fournisseur sans paiement associé acquitté', [
                'webhook_id' => $webhook->id,
                'event' => $webhook->event,
            ]);

            return;
        }

        /** @var Payment $payment */
        $payment = Payment::withoutTenancy()->findOrFail((int) $webhook->payment_id);

        if ($webhook->company_id !== null && (int) $payment->company_id !== (int) $webhook->company_id) {
            throw new ConflictHttpException('Incohérence de tenant : le paiement ciblé n\'appartient pas à l\'entreprise du webhook.');
        }

        if ($webhook->provider_id !== null && $payment->provider_id !== null && (int) $payment->provider_id !== (int) $webhook->provider_id) {
            throw new ConflictHttpException('Incohérence de fournisseur entre le webhook et le paiement ciblé.');
        }

        $payload = is_array($webhook->payload) ? $webhook->payload : [];
        $engine = app(PaymentEngineService::class);

        switch ((string) $webhook->event) {
            case 'payment.succeeded':
                $transactionId = $this->extractTransactionId($payload);
                $confirmData = [
                    'reason' => 'Confirmé par webhook fournisseur (#'.$webhook->id.')',
                ];
                if ($transactionId !== null) {
                    $confirmData['provider_transaction_id'] = $transactionId;
                }

                $amount = $this->extractMinorInt($payload['amount'] ?? $payload['data']['object']['amount'] ?? $payload['data']['object']['amount_total'] ?? null);
                if ($amount !== null) {
                    $confirmData['amount'] = $amount;
                }

                $engine->confirmPayment($payment, $confirmData);
                break;

            case 'payment.failed':
                $reason = $payload['error_message']
                    ?? $payload['payload']['error_message']
                    ?? $payload['data']['object']['last_payment_error']['message']
                    ?? 'Échec du paiement signalé par le fournisseur';

                $engine->failPayment($payment, is_string($reason) && $reason !== '' ? $reason : 'Échec du paiement');
                break;

            case 'payment.expired':
                $engine->expirePayment($payment, 'Expiré par le fournisseur de paiement');
                break;

            case 'payment.refunded':
                $this->handlePaymentRefunded($payment, $payload);
                break;

            default:
                Log::info('Événement webhook fournisseur informatif ignoré', [
                    'event' => $webhook->event,
                    'webhook_id' => $webhook->id,
                ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractTransactionId(array $payload): ?string
    {
        $object = is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [];
        $candidate = $payload['transaction_id']
            ?? $payload['payload']['transaction_id']
            ?? $object['payment_intent']
            ?? $object['latest_charge']
            ?? $object['id']
            ?? null;

        // Un objet de remboursement Stripe (`re_…`) n'est pas l'identifiant de la transaction d'origine.
        if (is_string($candidate) && str_starts_with($candidate, 're_') && is_string($object['payment_intent'] ?? null)) {
            $candidate = $object['payment_intent'];
        }

        return is_string($candidate) && $candidate !== '' ? $candidate : null;
    }

    /**
     * Remboursement signalé par le PSP :
     * - solde les remboursements locaux en attente (`pending`/`processing`) ;
     * - ou enregistre le delta d'un remboursement initié depuis le dashboard PSP
     *   (`amount_refunded` cumulé préféré à `amount` pour rester idempotent).
     *
     * @param  array<string, mixed>  $payload
     */
    private function handlePaymentRefunded(Payment $payment, array $payload): void
    {
        $refundService = app(RefundService::class);
        $object = is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [];

        $providerRefundId = $payload['refund_id'] ?? $object['refund_id'] ?? null;
        if (is_string($providerRefundId) && str_starts_with($providerRefundId, 'pi_')) {
            $providerRefundId = null;
        }

        $inFlight = Refund::withoutTenancy()
            ->where('payment_id', (int) $payment->id)
            ->whereIn('status', [RefundStatus::PENDING->value, RefundStatus::PROCESSING->value])
            ->orderBy('id')
            ->get();

        // `accountedMinor` = remboursés soldés + réservés par les remboursements en vol.
        $accountedMinor = (int) $payment->amount - $refundService->getRefundableAmount($payment);
        $settledMinor = max(0, $accountedMinor - (int) $inFlight->sum('amount'));

        $cumulative = $this->extractMinorInt($payload['amount_refunded'] ?? $object['amount_refunded'] ?? null);
        $singleAmount = $this->extractMinorInt($payload['amount'] ?? $object['amount'] ?? null);

        $targetCumulative = match (true) {
            $cumulative !== null => $cumulative,
            $singleAmount !== null => $accountedMinor + $singleAmount,
            // Sans montant explicite : solder les demandes locales en vol, sinon remboursement total.
            $inFlight->isNotEmpty() => $accountedMinor,
            default => (int) $payment->amount,
        };
        $targetCumulative = min((int) $payment->amount, max(0, $targetCumulative));

        foreach ($inFlight as $refund) {
            if ($settledMinor >= $targetCumulative) {
                break;
            }

            $amountToSettle = min((int) $refund->amount, $targetCumulative - $settledMinor);
            if ($amountToSettle <= 0) {
                continue;
            }

            if ($amountToSettle < (int) $refund->amount) {
                // Ajustement défensif du montant local à la confirmation partielle du PSP.
                $refund->forceFill(['amount' => $amountToSettle])->save();
            }

            $refundService->completeRefund($refund, is_string($providerRefundId) ? $providerRefundId : null);
            $settledMinor += $amountToSettle;
            $payment->refresh();
        }

        // Compléter un remboursement en vol convertit du réservé en soldé : `accountedMinor` ne change pas.
        $deltaMinor = $targetCumulative - max($accountedMinor, $settledMinor);
        if ($deltaMinor <= 0) {
            return;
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

    private function extractMinorInt(mixed $value): ?int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }

        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }

    private function isSyncQueue(): bool
    {
        return config('queue.default') === 'sync';
    }

    // ==================== Utilitaires ====================

    public function verifyProviderWebhookSignature(string $payload, string $signature, string $secret): bool
    {
        $expectedSignature = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expectedSignature, $signature);
    }
}
