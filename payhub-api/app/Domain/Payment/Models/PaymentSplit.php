<?php

/**
 * Modèle représentant un paiement fractionné
 * Permet de répartir un paiement entre plusieurs bénéficiaires
 */

namespace App\Domain\Payment\Models;

use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentSplit extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'payment_id',
        'recipient_id',
        'amount',
        'percentage',
        'status',
        'completed_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    public $timestamps = false;

    protected $casts = [
        'amount' => 'decimal:2',
        'percentage' => 'decimal:2',
        'completed_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    /**
     * Relation : Le split appartient à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Vérifie si le split est terminé
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * Marque le split comme terminé
     */
    public function markAsCompleted(): void
    {
        $this->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);
    }

    /**
     * Scope : Filtrer les splits en attente
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope : Filtrer les splits terminés
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function tenancyRelationPath(): ?string
    {
        return 'payment';
    }
}
