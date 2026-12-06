<?php

/**
 * Modèle représentant une transaction de portefeuille
 * Historique complet de toutes les opérations
 */

namespace App\Domain\Wallet\Models;

use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\WalletTransactionType;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'wallet_id',
        'payment_id',
        'type',
        'amount',
        'balance_before',
        'balance_after',
        'description',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'type' => WalletTransactionType::class,
        'amount' => 'decimal:4',
        'balance_before' => 'decimal:4',
        'balance_after' => 'decimal:4',
        'created_at' => 'datetime',
    ];

    /**
     * Indique si le modèle a des timestamps
     */
    public $timestamps = false;

    /**
     * Relation : La transaction appartient à un portefeuille
     *
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * Relation : La transaction peut être liée à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Raccourci pour obtenir le type label
     */
    public function getTypeLabelAttribute(): string
    {
        return $this->type?->label() ?? $this->type;
    }

    /**
     * Vérifie si c'est un crédit
     */
    public function isCredit(): bool
    {
        return $this->type?->isCredit() ?? false;
    }

    /**
     * Vérifie si c'est un débit
     */
    public function isDebit(): bool
    {
        return $this->type?->isDebit() ?? false;
    }

    /**
     * Récupère le montant absolu
     */
    public function getAbsoluteAmountAttribute(): float
    {
        return abs((float) $this->amount);
    }

    /**
     * Scope : Filtrer par type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope : Filtrer les crédits
     */
    public function scopeCredits($query)
    {
        return $query->whereIn('type', ['credit', 'refund']);
    }

    /**
     * Scope : Filtrer les débits
     */
    public function scopeDebits($query)
    {
        return $query->whereIn('type', ['debit', 'fee', 'payout']);
    }

    /**
     * Scope : Filtrer par période
     */
    public function scopeBetweenDates($query, string $start, string $end)
    {
        return $query->whereBetween('created_at', [$start, $end]);
    }

    public function tenancyRelationPath(): ?string
    {
        return 'wallet';
    }
}
