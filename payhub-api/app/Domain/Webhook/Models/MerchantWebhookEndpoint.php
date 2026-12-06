<?php

/**
 * Modèle représentant un endpoint webhook d'un marchand
 * Où la plateforme envoie les notifications
 */

namespace App\Domain\Webhook\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MerchantWebhookEndpoint extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'url',
        'secret',
        'environment',
        'events',
        'is_active',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'events' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'secret',
    ];

    /**
     * Relation : L'endpoint appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : L'endpoint a plusieurs livraisons
     *
     * @return HasMany<MerchantWebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(MerchantWebhookDelivery::class);
    }

    /**
     * Vérifie si l'endpoint est actif
     */
    public function isActive(): bool
    {
        return $this->is_active;
    }

    /**
     * Vérifie si l'endpoint supporte un événement donné
     */
    public function supportsEvent(string $event): bool
    {
        if (empty($this->events)) {
            return true; // Tous les événements sont supportés
        }

        return in_array($event, $this->events);
    }

    /**
     * Vérifie la signature du webhook
     */
    public function verifySignature(string $payload, string $signature): bool
    {
        if (empty($this->secret)) {
            return true; // Pas de secret configuré
        }

        $expectedSignature = hash_hmac('sha256', $payload, $this->secret);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Génère une signature pour un payload
     */
    public function generateSignature(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->secret ?? '');
    }

    /**
     * Scope : Filtrer les endpoints actifs
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope : Filtrer par événement
     */
    public function scopeForEvent($query, string $event)
    {
        return $query->where(function ($q) use ($event) {
            $q->whereNull('events')
                ->orWhereJsonContains('events', $event);
        });
    }

    /**
     * Scope : Filtrer par environnement
     */
    public function scopeByEnvironment($query, string $environment)
    {
        return $query->where('environment', $environment);
    }
}
