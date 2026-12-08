<?php

/**
 * Modèle représentant l'historique des statuts d'un fournisseur
 */

namespace App\Domain\Provider\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderStatusHistory extends Model
{
    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'provider_id',
        'old_status',
        'new_status',
        'reason',
    ];

    /**
     * Indique si le modèle a des timestamps
     */
    public $timestamps = false;

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'created_at' => 'datetime',
    ];

    /**
     * Relation : L'historique appartient à un fournisseur
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Scope : Filtrer par statut
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('new_status', $status);
    }
}
