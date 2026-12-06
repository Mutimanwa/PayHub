<?php

/**
 * Modèle représentant un abonnement
 * Gère les paiements récurrents
 */

namespace App\Domain\Subscription\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\SubscriptionInterval;
use App\Shared\Enums\SubscriptionStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subscription extends Model
{
    use BelongsToCompany, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'payment_id',
        'customer_id',
        'plan_id',
        'plan_name',
        'amount',
        'currency',
        'interval',
        'interval_count',
        'status',
        'starts_at',
        'expires_at',
        'cancelled_at',
        'trial_ends_at',
        'metadata',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'amount' => 'decimal:2',
        'interval' => SubscriptionInterval::class,
        'status' => SubscriptionStatus::class,
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'trial_ends_at' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * Relation : L'abonnement appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : L'abonnement est lié à un paiement initial
     *
     * @return BelongsTo<Payment, $this>
     */
    public function initialPayment(): BelongsTo
    {
        return $this->belongsTo(Payment::class, 'payment_id');
    }

    /**
     * Relation : L'abonnement a plusieurs factures
     *
     * @return HasMany<SubscriptionInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Raccourci pour obtenir l'intervalle label
     */
    public function getIntervalLabelAttribute(): string
    {
        return $this->interval?->label() ?? $this->interval;
    }

    /**
     * Vérifie si l'abonnement est actif
     */
    public function isActive(): bool
    {
        return $this->status?->isActive() ?? false;
    }

    /**
     * Vérifie si l'abonnement peut être renouvelé
     */
    public function canRenew(): bool
    {
        return $this->status?->canRenew() ?? false;
    }

    /**
     * Vérifie si l'abonnement est en période d'essai
     */
    public function isInTrial(): bool
    {
        return $this->status === SubscriptionStatus::TRIAL
            && ($this->trial_ends_at === null || $this->trial_ends_at->isFuture());
    }

    /**
     * Vérifie si l'abonnement a expiré
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Calcule la prochaine date de facturation
     */
    public function getNextBillingDate(): ?Carbon
    {
        if (! $this->isActive()) {
            return null;
        }

        $lastBilling = $this->invoices()
            ->where('status', 'paid')
            ->orderBy('period_end', 'desc')
            ->first();

        if ($lastBilling) {
            return $lastBilling->period_end;
        }

        return $this->starts_at;
    }

    /**
     * Calcule la date de fin de la période en cours
     */
    public function getCurrentPeriodEnd(): ?Carbon
    {
        if (! $this->isActive()) {
            return null;
        }

        $nextBilling = $this->getNextBillingDate();

        if (! $nextBilling) {
            return null;
        }

        // Ajouter l'intervalle
        $intervalDays = $this->interval->days() * $this->interval_count;

        return $nextBilling->copy()->addDays($intervalDays);
    }

    /**
     * Renouvelle l'abonnement
     */
    public function renew(): void
    {
        if (! $this->canRenew()) {
            throw new \InvalidArgumentException('Cet abonnement ne peut pas être renouvelé.');
        }

        $this->status = SubscriptionStatus::ACTIVE;
        $this->save();
    }

    /**
     * Annule l'abonnement
     */
    public function cancel(?string $reason = null): void
    {
        if ($this->status->isFinal()) {
            throw new \InvalidArgumentException('Cet abonnement est déjà terminé.');
        }

        $this->status = SubscriptionStatus::CANCELLED;
        $this->cancelled_at = now();
        $this->save();

        // TODO: Déclencher l'événement SubscriptionCancelled
    }

    /**
     * Met l'abonnement en retard
     */
    public function markAsPastDue(): void
    {
        $this->status = SubscriptionStatus::PAST_DUE;
        $this->save();
    }

    /**
     * Active l'abonnement
     */
    public function activate(): void
    {
        $this->status = SubscriptionStatus::ACTIVE;
        $this->save();
    }

    /**
     * Scope : Filtrer les abonnements actifs
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', [
            SubscriptionStatus::ACTIVE->value,
            SubscriptionStatus::TRIAL->value,
        ]);
    }

    /**
     * Scope : Filtrer les abonnements en retard
     */
    public function scopePastDue($query)
    {
        return $query->where('status', SubscriptionStatus::PAST_DUE->value);
    }

    /**
     * Scope : Filtrer par client
     */
    public function scopeForCustomer($query, string $customerId)
    {
        return $query->where('customer_id', $customerId);
    }

    /**
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }
}
