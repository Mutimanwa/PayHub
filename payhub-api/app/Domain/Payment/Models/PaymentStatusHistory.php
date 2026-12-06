<?php

/**
 * Modèle représentant l'historique des statuts d'un paiement
 * Permet de tracer toutes les transitions de statut
 */

namespace App\Domain\Payment\Models;

use App\Domain\Identity\Models\User;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentStatusHistory extends Model
{
    use BelongsToCompany;

    /**
     * Indique si le modèle a des timestamps
     */
    public $timestamps = false;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'payment_id',
        'user_id',
        'old_status',
        'new_status',
        'reason',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'created_at' => 'datetime',
        'old_status' => PaymentStatus::class,
        'new_status' => PaymentStatus::class,
    ];

    /**
     * Relation : L'historique appartient à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Relation : L'historique a été créé par un utilisateur
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Raccourci pour obtenir l'ancien statut label
     */
    public function getOldStatusLabelAttribute(): string
    {
        return $this->old_status?->label() ?? $this->old_status;
    }

    /**
     * Raccourci pour obtenir le nouveau statut label
     */
    public function getNewStatusLabelAttribute(): string
    {
        return $this->new_status?->label() ?? $this->new_status;
    }

    /**
     * Scope : Filtrer par paiement
     */
    public function scopeForPayment($query, int $paymentId)
    {
        return $query->where('payment_id', $paymentId);
    }

    /**
     * Scope : Filtrer par nouveau statut
     */
    public function scopeWithNewStatus($query, string $status)
    {
        return $query->where('new_status', $status);
    }

    public function tenancyRelationPath(): ?string
    {
        return 'payment';
    }
}
