<?php

/**
 * Modèle représentant une méthode de paiement d'un fournisseur
 * Exemple: Orange Money, M-Pesa, Visa, Mastercard, etc.
 */

namespace App\Domain\Provider\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderMethod extends Model
{
    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'provider_id',
        'name',
        'code',
    ];

    /**
     * Relation : Une méthode appartient à un fournisseur
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Raccourci pour obtenir le nom complet (Provider + Method)
     */
    public function getFullNameAttribute(): string
    {
        return $this->provider->name.' - '.$this->name;
    }

    /**
     * Scope : Filtrer par code
     */
    public function scopeByCode($query, string $code)
    {
        return $query->where('code', $code);
    }
}
