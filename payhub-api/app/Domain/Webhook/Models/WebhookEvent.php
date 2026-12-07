<?php

/**
 * Modèle représentant un événement webhook à traiter
 * File d'attente des événements à envoyer aux marchands
 */

namespace App\Domain\Webhook\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\WebhookStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookEvent extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'event_type',
        'payload',
        'status',
        'attempts',
        'max_attempts',
        'processed_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'payload' => 'array',
        'status' => WebhookStatus::class,
        'attempts' => 'integer',
        'max_attempts' => 'integer',
        'processed_at' => 'datetime',
    ];

    /**
     * Relation : L'événement appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Vérifie si l'événement est terminé
     */
    public function isFinal(): bool
    {
        return $this->status?->isFinal() ?? false;
    }

    /**
     * Vérifie si l'événement peut être relancé
     */
    public function canRetry(): bool
    {
        return $this->status?->canRetry() ?? false;
    }

    /**
     * Marque l'événement comme en traitement
     */
    public function markAsProcessing(): void
    {
        $this->update(['status' => WebhookStatus::PROCESSING->value]);
    }

    /**
     * Marque l'événement comme livré
     */
    public function markAsDelivered(): void
    {
        $this->update([
            'status' => WebhookStatus::DELIVERED->value,
            'processed_at' => now(),
        ]);
    }

    /**
     * Marque l'événement comme échoué
     */
    public function markAsFailed(): void
    {
        $this->update(['status' => WebhookStatus::FAILED->value]);
    }

    /**
     * Prépare une nouvelle tentative
     */
    public function prepareRetry(): void
    {
        $this->attempts++;
        $this->status = WebhookStatus::PENDING;
        $this->save();
    }

    /**
     * Scope : Filtrer les événements en attente
     */
    public function scopePending($query)
    {
        return $query->where('status', WebhookStatus::PENDING->value);
    }

    /**
     * Scope : Filtrer les événements à relancer
     */
    public function scopeRetryable($query)
    {
        return $query->whereIn('status', [
            WebhookStatus::FAILED->value,
            WebhookStatus::RETRY->value,
        ])->where('attempts', '<', 'max_attempts');
    }

    /**
     * Scope : Filtrer par type d'événement
     */
    public function scopeByType($query, string $eventType)
    {
        return $query->where('event_type', $eventType);
    }
}
