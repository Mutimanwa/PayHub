<?php

/**
 * Modèle représentant une livraison de webhook vers un marchand
 * Trace toutes les tentatives d'envoi (M3 : UUID stable + backoff configurable).
 */

namespace App\Domain\Webhook\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Infrastructure\PaymentProviders\Support\SecretRedactor;
use App\Shared\Enums\WebhookStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MerchantWebhookDelivery extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'uuid',
        'company_id',
        'payment_id',
        'webhook_event_id',
        'endpoint_id',
        'event',
        'payload',
        'response_code',
        'response_body',
        'error_message',
        'attempts',
        'next_retry_at',
        'status',
        'delivered_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'payload' => 'array',
        'status' => WebhookStatus::class,
        'attempts' => 'integer',
        'response_code' => 'integer',
        'next_retry_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'response_body',
        'error_message',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $delivery): void {
            if (empty($delivery->uuid)) {
                $delivery->uuid = (string) Str::uuid();
            }
        });
    }

    /**
     * Relation : La livraison appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : La livraison est liée à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<MerchantWebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(MerchantWebhookEndpoint::class, 'endpoint_id');
    }

    /**
     * @return BelongsTo<WebhookEvent, $this>
     */
    public function webhookEvent(): BelongsTo
    {
        return $this->belongsTo(WebhookEvent::class, 'webhook_event_id');
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? '';
    }

    public function publicId(): string
    {
        if (empty($this->uuid)) {
            $this->forceFill(['uuid' => (string) Str::uuid()])->save();
        }

        return (string) $this->uuid;
    }

    /**
     * Vérifie si la livraison a réussi
     */
    public function isDelivered(): bool
    {
        return $this->status === WebhookStatus::DELIVERED;
    }

    /**
     * Vérifie si la livraison a échoué définitivement
     */
    public function isFailed(): bool
    {
        return $this->status === WebhookStatus::FAILED;
    }

    /**
     * Rejeu manuel autorisé sur échec (même après épuisement des tentatives automatiques)
     * ou sur une livraison en attente dont l'échéance est atteinte ; jamais sur un doublon livré/en cours.
     */
    public function canRetry(): bool
    {
        if (in_array($this->status, [WebhookStatus::FAILED, WebhookStatus::RETRY], true)) {
            return true;
        }

        if ($this->status === WebhookStatus::PENDING) {
            return $this->next_retry_at === null || $this->next_retry_at->lte(now());
        }

        return false;
    }

    public function markAsProcessing(): void
    {
        $this->update(['status' => WebhookStatus::PROCESSING->value]);
    }

    /**
     * Marque la livraison comme réussie
     */
    public function markAsDelivered(int $responseCode, ?string $responseBody = null): void
    {
        $maxBytes = max(256, (int) config('payhub.webhooks.response_body_max_bytes', 2048));

        $this->update([
            'status' => WebhookStatus::DELIVERED->value,
            'response_code' => $responseCode,
            'response_body' => SecretRedactor::truncate(SecretRedactor::text($responseBody ?? ''), $maxBytes),
            'error_message' => null,
            'next_retry_at' => null,
            'delivered_at' => now(),
        ]);
    }

    /**
     * Marque la livraison comme définitivement échouée
     */
    public function markAsFailed(string $errorMessage, ?int $responseCode = null, ?string $responseBody = null): void
    {
        $maxBytes = max(256, (int) config('payhub.webhooks.response_body_max_bytes', 2048));

        $this->update([
            'status' => WebhookStatus::FAILED->value,
            'error_message' => mb_substr(SecretRedactor::text($errorMessage), 0, 1000),
            'response_code' => $responseCode,
            'response_body' => $responseBody !== null
                ? SecretRedactor::truncate(SecretRedactor::text($responseBody), $maxBytes)
                : $this->response_body,
            'next_retry_at' => null,
        ]);
    }

    /**
     * Enregistre une tentative échouée qui sera rejouée automatiquement par la queue.
     */
    public function scheduleNextRetry(?int $responseCode, string $error, ?string $responseBody, int $delaySeconds): void
    {
        $maxBytes = max(256, (int) config('payhub.webhooks.response_body_max_bytes', 2048));

        $this->update([
            'status' => WebhookStatus::PENDING->value,
            'response_code' => $responseCode,
            'response_body' => $responseBody !== null
                ? SecretRedactor::truncate(SecretRedactor::text($responseBody), $maxBytes)
                : null,
            'error_message' => mb_substr(SecretRedactor::text($error), 0, 1000),
            'next_retry_at' => now()->addSeconds(max(1, $delaySeconds)),
        ]);
    }

    /**
     * Prépare une nouvelle tentative (compatibilité M1 : utilise désormais le backoff M3).
     */
    public function prepareRetry(int $maxAttempts = 5): void
    {
        $this->status = WebhookStatus::PENDING;
        $this->next_retry_at = $this->calculateNextRetry();
        $this->save();
    }

    /**
     * Prépare un rejeu manuel immédiat sans incrémenter artificiellement `attempts`
     * (le compteur n'augmente qu'à l'envoi effectif dans DeliverMerchantWebhook).
     */
    public function prepareManualRetry(): void
    {
        $this->update([
            'status' => WebhookStatus::PENDING->value,
            'next_retry_at' => now(),
            'error_message' => null,
        ]);
    }

    /**
     * Délai avant la prochaine tentative : `[60, 300, 900, 3600, 21600]` par défaut.
     */
    public function calculateNextRetry(): Carbon
    {
        return now()->addSeconds(self::retryDelayForAttempt(max(1, (int) $this->attempts)));
    }

    public static function retryDelayForAttempt(int $failedAttempt): int
    {
        /** @var list<int> $delays */
        $delays = array_values((array) config('payhub.webhooks.retry_delays', [60, 300, 900, 3600, 21600]));
        if ($delays === []) {
            $delays = [60, 300, 900, 3600, 21600];
        }

        $index = min(max(0, $failedAttempt - 1), count($delays) - 1);

        return max(1, (int) $delays[$index]);
    }

    public static function maxAttempts(): int
    {
        return max(1, (int) config('payhub.webhooks.max_retries', 5));
    }

    /**
     * Scope : Filtrer les livraisons en attente
     */
    public function scopePending($query)
    {
        return $query->where('status', WebhookStatus::PENDING->value);
    }

    /**
     * Scope : Livraisons automatiquement relançables à maturité (file de secours hors worker).
     */
    public function scopeRetryable($query)
    {
        return $query->whereIn('status', [WebhookStatus::PENDING->value, WebhookStatus::RETRY->value, WebhookStatus::FAILED->value])
            ->where('attempts', '<', self::maxAttempts())
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now());
    }

    /**
     * Scope : Filtrer par événement
     */
    public function scopeForEvent($query, string $event)
    {
        return $query->where('event', $event);
    }
}
