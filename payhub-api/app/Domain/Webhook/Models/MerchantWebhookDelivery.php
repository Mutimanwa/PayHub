<?php

/**
 * Modèle représentant une livraison de webhook vers un marchand
 * Trace toutes les tentatives d'envoi
 */

namespace App\Domain\Webhook\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\WebhookStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantWebhookDelivery extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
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
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si la livraison a réussi
     */
    public function isDelivered(): bool
    {
        return $this->status === WebhookStatus::DELIVERED;
    }

    /**
     * Vérifie si la livraison a échoué
     */
    public function isFailed(): bool
    {
        return $this->status === WebhookStatus::FAILED;
    }

    /**
     * Vérifie si la livraison peut être relancée
     */
    public function canRetry(): bool
    {
        return $this->status?->canRetry() ?? false;
    }

    /**
     * Marque la livraison comme réussie
     */
    public function markAsDelivered(int $responseCode, ?string $responseBody = null): void
    {
        $this->update([
            'status' => WebhookStatus::DELIVERED->value,
            'response_code' => $responseCode,
            'response_body' => $responseBody,
            'delivered_at' => now(),
        ]);
    }

    /**
     * Marque la livraison comme échouée
     */
    public function markAsFailed(string $errorMessage, ?int $responseCode = null): void
    {
        $this->update([
            'status' => WebhookStatus::FAILED->value,
            'error_message' => $errorMessage,
            'response_code' => $responseCode,
        ]);
    }

    /**
     * Prépare une nouvelle tentative
     */
    public function prepareRetry(int $maxAttempts = 5): void
    {
        $this->attempts++;
        $this->status = WebhookStatus::PENDING;
        $this->next_retry_at = $this->calculateNextRetry();
        $this->save();
    }

    /**
     * Calcule le prochain délai de retry
     */
    private function calculateNextRetry(): Carbon
    {
        $delay = min(pow(2, $this->attempts - 1), 3600) * 5; // 5s, 10s, 20s, 40s, 1m20s, ...

        return now()->addSeconds($delay);
    }

    /**
     * Scope : Filtrer les livraisons en attente
     */
    public function scopePending($query)
    {
        return $query->where('status', WebhookStatus::PENDING->value);
    }

    /**
     * Scope : Filtrer les livraisons à relancer
     */
    public function scopeRetryable($query)
    {
        return $query->where('status', WebhookStatus::FAILED->value)
            ->where('attempts', '<', 5)
            ->where(function ($q) {
                $q->whereNull('next_retry_at')
                    ->orWhere('next_retry_at', '<=', now());
            });
    }

    /**
     * Scope : Filtrer par événement
     */
    public function scopeForEvent($query, string $event)
    {
        return $query->where('event', $event);
    }
}
