<?php

/**
 * Modèle représentant une facture d'abonnement
 * Gère la facturation récurrente
 */

namespace App\Domain\Subscription\Models;

use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\InvoiceStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionInvoice extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'subscription_id',
        'payment_id',
        'invoice_number',
        'amount',
        'currency',
        'status',
        'period_start',
        'period_end',
        'due_date',
        'paid_at',
        'metadata',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'amount' => 'decimal:2',
        'status' => InvoiceStatus::class,
        'period_start' => 'datetime',
        'period_end' => 'datetime',
        'due_date' => 'datetime',
        'paid_at' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * Relation : La facture appartient à un abonnement
     *
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * Relation : La facture est liée à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si la facture est payée
     */
    public function isPaid(): bool
    {
        return $this->status?->isPaid() ?? false;
    }

    /**
     * Vérifie si la facture peut être payée
     */
    public function canBePaid(): bool
    {
        return $this->status?->canBePaid() ?? false;
    }

    /**
     * Vérifie si la facture est en retard
     */
    public function isOverdue(): bool
    {
        return $this->status === InvoiceStatus::OVERDUE
            || ($this->due_date !== null && $this->due_date->isPast());
    }

    /**
     * Marque la facture comme envoyée
     */
    public function markAsSent(): void
    {
        $this->update(['status' => InvoiceStatus::SENT->value]);
    }

    /**
     * Marque la facture comme payée
     */
    public function markAsPaid(int $paymentId): void
    {
        $this->update([
            'status' => InvoiceStatus::PAID->value,
            'payment_id' => $paymentId,
            'paid_at' => now(),
        ]);
    }

    /**
     * Marque la facture comme en retard
     */
    public function markAsOverdue(): void
    {
        $this->update(['status' => InvoiceStatus::OVERDUE->value]);
    }

    /**
     * Marque la facture comme annulée
     */
    public function markAsCancelled(): void
    {
        $this->update(['status' => InvoiceStatus::CANCELLED->value]);
    }

    /**
     * Scope : Filtrer les factures impayées
     */
    public function scopeUnpaid($query)
    {
        return $query->whereIn('status', [
            InvoiceStatus::SENT->value,
            InvoiceStatus::OVERDUE->value,
        ]);
    }

    /**
     * Scope : Filtrer les factures en retard
     */
    public function scopeOverdue($query)
    {
        return $query->where('status', InvoiceStatus::OVERDUE->value)
            ->orWhere(function ($q) {
                $q->where('status', InvoiceStatus::SENT->value)
                    ->where('due_date', '<', now());
            });
    }

    /**
     * Scope : Filtrer par abonnement
     */
    public function scopeForSubscription($query, int $subscriptionId)
    {
        return $query->where('subscription_id', $subscriptionId);
    }

    public function tenancyRelationPath(): ?string
    {
        return 'subscription';
    }
}
