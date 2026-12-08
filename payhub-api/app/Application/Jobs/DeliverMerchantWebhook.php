<?php

declare(strict_types=1);

namespace App\Application\Jobs;

use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Models\WebhookEvent;
use App\Shared\Enums\WebhookStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Livre un webhook sortant marchand sur la queue `webhooks`.
 *
 * - Enveloppe JSON immuable stockée dans `merchant_webhook_deliveries.payload` ;
 * - Signature `X-PayHub-Signature: t=<unix>,v1=<hmac_sha256("{t}.{raw_body}")>` ;
 * - En-têtes `X-PayHub-Event` et `X-PayHub-Delivery: <uuid>` ;
 * - Timeout `payhub.webhooks.timeout` (10 s par défaut), connectTimeout 5 s ;
 * - Backoff `[60, 300, 900, 3600, 21600]` piloté par le compteur persistant `attempts` ;
 * - Revendication atomique (CAS) : deux workers ne livrent jamais deux fois la même ligne.
 */
class DeliverMerchantWebhook implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries;

    public int $timeout;

    public function __construct(public readonly int $deliveryId)
    {
        $this->tries = MerchantWebhookDelivery::maxAttempts();
        $this->timeout = max(5, (int) config('payhub.webhooks.timeout', 10)) + 5;
        $this->onQueue((string) config('payhub.webhooks.queue', 'webhooks'));
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        /** @var list<int> $delays */
        $delays = array_values((array) config('payhub.webhooks.retry_delays', [60, 300, 900, 3600, 21600]));

        return $delays !== [] ? $delays : [60, 300, 900, 3600, 21600];
    }

    public function handle(): void
    {
        // Revendication atomique : seules les lignes en attente/rejeu peuvent être envoyées.
        $claimed = MerchantWebhookDelivery::withoutTenancy()
            ->whereKey($this->deliveryId)
            ->whereIn('status', [
                WebhookStatus::PENDING->value,
                WebhookStatus::RETRY->value,
                WebhookStatus::FAILED->value,
            ])
            ->update([
                'status' => WebhookStatus::PROCESSING->value,
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            return; // Déjà livrée, supprimée ou prise en charge par un autre worker.
        }

        /** @var MerchantWebhookDelivery|null $delivery */
        $delivery = MerchantWebhookDelivery::withoutTenancy()->find($this->deliveryId);
        if ($delivery === null) {
            return;
        }

        /** @var MerchantWebhookEndpoint|null $endpoint */
        $endpoint = MerchantWebhookEndpoint::withoutTenancy()->find((int) $delivery->endpoint_id);

        if ($endpoint === null || ! $endpoint->isActive()) {
            $delivery->markAsFailed('Endpoint webhook inactif ou inexistant.');
            $this->syncParentEvent($delivery);

            return;
        }

        $secret = (string) ($endpoint->secret ?? '');
        if ($secret === '') {
            $delivery->markAsFailed('Secret de signature manquant sur l\'endpoint webhook.');
            $this->syncParentEvent($delivery);

            return;
        }

        $rawBody = (string) json_encode(
            $delivery->payload ?? new \stdClass,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        $timestamp = now()->getTimestamp();
        $signature = $endpoint->generatePayHubSignature($rawBody, $timestamp);
        $timeoutSeconds = max(1, (int) config('payhub.webhooks.timeout', 10));

        try {
            $response = Http::connectTimeout(5)
                ->timeout($timeoutSeconds)
                ->withBody($rawBody, 'application/json')
                ->withHeaders([
                    'Accept' => 'application/json',
                    'User-Agent' => 'PayHub-Webhooks/1.0',
                    'X-PayHub-Signature' => $signature,
                    'X-PayHub-Event' => (string) $delivery->event,
                    'X-PayHub-Delivery' => $delivery->publicId(),
                ])
                ->send('POST', (string) $endpoint->url);

            if ($response->successful()) {
                $delivery->markAsDelivered($response->status(), $response->body());
                $this->syncParentEvent($delivery);

                return;
            }

            $this->recordFailure(
                $delivery,
                $response->status(),
                "HTTP {$response->status()} lors de la livraison du webhook marchand.",
                $response->body(),
            );
        } catch (ConnectionException $e) {
            $this->recordFailure($delivery, null, 'Connexion au endpoint marchand impossible/expirée : '.$e->getMessage(), null);
        } catch (Throwable $e) {
            $this->recordFailure($delivery, null, 'Erreur de livraison webhook : '.$e->getMessage(), null);
        }
    }

    private function recordFailure(
        MerchantWebhookDelivery $delivery,
        ?int $statusCode,
        string $message,
        ?string $body,
    ): void {
        $attempt = max(1, (int) $delivery->attempts);
        $maxAttempts = MerchantWebhookDelivery::maxAttempts();

        if ($attempt >= $maxAttempts) {
            $delivery->markAsFailed($message, $statusCode, $body);
            $this->syncParentEvent($delivery);

            Log::error('Livraison webhook marchand définitivement échouée', [
                'delivery_id' => $delivery->id,
                'delivery_uuid' => $delivery->uuid,
                'company_id' => $delivery->company_id,
                'event' => $delivery->event,
                'attempts' => $attempt,
                'http_code' => $statusCode,
            ]);

            return;
        }

        $delay = MerchantWebhookDelivery::retryDelayForAttempt($attempt);
        $delivery->scheduleNextRetry($statusCode, $message, $body, $delay);
        $this->syncParentEvent($delivery);

        // En file `sync` (tests / développement), `release()` est sans effet : la ligne reste
        // `pending` avec `next_retry_at` et pourra être reprise par le scheduler ou manuellement.
        // En file `database` / `redis`, le worker replanifie ce même job après `$delay` secondes.
        if ($this->job !== null) {
            $this->release($delay);
        }
    }

    private function syncParentEvent(MerchantWebhookDelivery $delivery): void
    {
        if ($delivery->webhook_event_id === null) {
            return;
        }

        /** @var WebhookEvent|null $event */
        $event = WebhookEvent::withoutTenancy()->find((int) $delivery->webhook_event_id);
        if ($event === null) {
            return;
        }

        $statuses = MerchantWebhookDelivery::withoutTenancy()
            ->where('webhook_event_id', (int) $event->id)
            ->toBase()
            ->pluck('status')
            ->map(static fn (mixed $s): string => (string) $s);

        $newStatus = match (true) {
            $statuses->isNotEmpty() && $statuses->every(fn (string $s): bool => $s === WebhookStatus::DELIVERED->value) => WebhookStatus::DELIVERED,
            $statuses->isNotEmpty() && $statuses->every(fn (string $s): bool => $s === WebhookStatus::FAILED->value) => WebhookStatus::FAILED,
            default => WebhookStatus::PENDING,
        };

        $event->update([
            'status' => $newStatus->value,
            'attempts' => (int) MerchantWebhookDelivery::withoutTenancy()->where('webhook_event_id', (int) $event->id)->max('attempts'),
            'processed_at' => $newStatus === WebhookStatus::DELIVERED ? now() : null,
        ]);
    }
}
