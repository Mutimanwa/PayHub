<?php

/**
 * Modèle représentant un log d'appel à un fournisseur
 * Permet de tracer toutes les communications avec les fournisseurs
 */

namespace App\Domain\Provider\Models;

use App\Domain\Payment\Models\Payment;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderLog extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'provider_id',
        'payment_id',
        'operation',
        'request',
        'response',
        'http_code',
        'duration_ms',
        'created_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'request' => 'array',
        'response' => 'array',
        'http_code' => 'integer',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
    ];

    /**
     * Indique si le modèle a des timestamps
     */
    public $timestamps = false;

    /**
     * Relation : Le log appartient à un fournisseur
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Relation : Le log appartient à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Vérifie si la requête a réussi
     */
    public function isSuccess(): bool
    {
        return $this->http_code >= 200 && $this->http_code < 300;
    }

    /**
     * Récupère le temps d'exécution en secondes
     */
    public function getDurationInSecondsAttribute(): float
    {
        return $this->duration_ms / 1000;
    }

    /**
     * Scope : Filtrer les logs d'erreur
     */
    public function scopeErrors($query)
    {
        return $query->where('http_code', '>=', 400);
    }

    /**
     * Scope : Filtrer par date
     */
    public function scopeBetweenDates($query, string $start, string $end)
    {
        return $query->whereBetween('created_at', [$start, $end]);
    }

    /**
     * Scope : Filtrer par fournisseur
     */
    public function scopeForProvider($query, int $providerId)
    {
        return $query->where('provider_id', $providerId);
    }

    public function tenancyRelationPath(): ?string
    {
        return 'payment';
    }
}
