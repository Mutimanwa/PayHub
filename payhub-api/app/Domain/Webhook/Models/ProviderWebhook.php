<?php

/**
 * Modèle représentant un webhook reçu d'un fournisseur de paiement
 * Gère la réception et le traitement des webhooks entrants
 */

namespace App\Domain\Webhook\Models;

use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\Provider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderWebhook extends Model
{
    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'provider_id',
        'payment_id',
        'event',
        'payload',
        'status',
        'received_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'payload' => 'array',
        'received_at' => 'datetime',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'payload',
    ];

    /**
     * Relation : Le webhook appartient à un fournisseur
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Relation : Le webhook est lié à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Vérifie si le webhook a été traité
     */
    public function isProcessed(): bool
    {
        return $this->status === 'processed';
    }

    /**
     * Vérifie si le webhook a échoué
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    /**
     * Marque le webhook comme traité
     */
    public function markAsProcessed(): void
    {
        $this->update(['status' => 'processed']);
    }

    /**
     * Marque le webhook comme échoué
     */
    public function markAsFailed(): void
    {
        $this->update(['status' => 'failed']);
    }

    /**
     * Scope : Filtrer les webhooks non traités
     */
    public function scopePending($query)
    {
        return $query->where('status', 'received');
    }

    /**
     * Scope : Filtrer par fournisseur
     */
    public function scopeForProvider($query, int $providerId)
    {
        return $query->where('provider_id', $providerId);
    }

    /**
     * Scope : Filtrer par événement
     */
    public function scopeForEvent($query, string $event)
    {
        return $query->where('event', $event);
    }
}
