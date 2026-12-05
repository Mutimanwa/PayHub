<?php

/**
 * Modèle représentant les métadonnées d'un paiement
 * Stocke des informations additionnelles flexibles
 */

namespace App\Domain\Payment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentMetadata extends Model
{
    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'payment_id',
        'key',
        'value',
    ];

    /**
     * Relation : La métadonnée appartient à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Scope : Filtrer par clé
     */
    public function scopeByKey($query, string $key)
    {
        return $query->where('key', $key);
    }
}
