<?php

/**
 * Modèle représentant un endpoint webhook d'un marchand
 * Où la plateforme envoie les notifications
 */

namespace App\Domain\Webhook\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Webhook\Support\TimestampedHmacSignature;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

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

        if (in_array('*', $this->events, true) || in_array($event, $this->events, true)) {
            return true;
        }

        $prefix = explode('.', $event, 2)[0];

        return $prefix !== '' && in_array($prefix.'.*', $this->events, true);
    }

    /**
     * Vérifie la signature du webhook
     */
    public function verifySignature(string $payload, string $signature): bool
    {
        if (empty($this->secret) || $signature === '') {
            return false; // Un endpoint sans secret ne valide jamais une signature.
        }

        $expectedSignature = hash_hmac('sha256', $payload, $this->secret);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Secret chiffré au repos pour les nouvelles écritures, rétrocompatible en lecture
     * avec d'éventuels endpoints créés en clair avant M3.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function secret(): Attribute
    {
        return Attribute::make(
            get: static function (?string $value): ?string {
                if ($value === null || $value === '' || ! str_starts_with($value, 'eyJpdiI6')) {
                    return $value;
                }

                try {
                    $decrypted = Crypt::decryptString($value);

                    return is_string($decrypted) ? $decrypted : null;
                } catch (DecryptException) {
                    return null;
                }
            },
            set: static fn (?string $value): ?string => ($value === null || $value === '')
                ? $value
                : Crypt::encryptString($value),
        );
    }

    /**
     * Génère une signature HMAC-SHA256 simple (compatibilité historique).
     */
    public function generateSignature(string $payload): string
    {
        return hash_hmac('sha256', $payload, (string) ($this->secret ?? ''));
    }

    /**
     * Signature M3 `t=<timestamp>,v1=<hmac_sha256("{t}.{raw_body}")>` pour `X-PayHub-Signature`.
     */
    public function generatePayHubSignature(string $rawBody, ?int $timestamp = null): string
    {
        return TimestampedHmacSignature::sign($rawBody, (string) ($this->secret ?? ''), $timestamp);
    }

    /**
     * Vérifie un en-tête `X-PayHub-Signature` reçu côté marchand (utile pour la DX et les tests).
     */
    public function verifyPayHubSignature(string $rawBody, ?string $header, int $toleranceSeconds = 300): bool
    {
        return TimestampedHmacSignature::verify(
            $rawBody,
            (string) ($this->secret ?? ''),
            $header,
            $toleranceSeconds,
        );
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
        $prefix = explode('.', $event, 2)[0];

        return $query->where(function ($q) use ($event, $prefix) {
            $q->whereNull('events')
                ->orWhereJsonContains('events', $event)
                ->orWhereJsonContains('events', '*');

            if ($prefix !== '') {
                $q->orWhereJsonContains('events', $prefix.'.*');
            }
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
