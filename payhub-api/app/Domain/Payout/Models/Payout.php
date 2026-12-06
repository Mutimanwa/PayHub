<?php

/**
 * Modèle représentant un retrait (payout)
 * Gère les retraits d'argent vers les comptes des entreprises
 */

namespace App\Domain\Payout\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Shared\Enums\PayoutMethod;
use App\Shared\Enums\PayoutStatus;
use App\Shared\Tenancy\BelongsToCompany;
use App\Shared\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payout extends Model
{
    use BelongsToCompany, HasUuid;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'uuid',
        'company_id',
        'provider_id',
        'amount',
        'currency',
        'payout_method',
        'destination_details',
        'status',
        'reference',
        'provider_payout_id',
        'processed_at',
        'cancelled_at',
        'failure_reason',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'amount' => 'integer',
        'provider_id' => 'integer',
        'status' => PayoutStatus::class,
        'payout_method' => PayoutMethod::class,
        'destination_details' => 'array',
        'processed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /**
     * Relation : Le retrait appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Relation : Le retrait a plusieurs transactions de wallet
     *
     * @return HasMany<WalletTransaction, $this>
     */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class, 'source_id', 'id')
            ->where('source_type', 'payout');
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Raccourci pour obtenir la méthode label
     */
    public function getPayoutMethodLabelAttribute(): string
    {
        return $this->payout_method?->label() ?? $this->payout_method;
    }

    /**
     * Vérifie si le retrait est terminé
     */
    public function isFinal(): bool
    {
        return $this->status?->isFinal() ?? false;
    }

    /**
     * Vérifie si le retrait peut être annulé
     */
    public function canBeCancelled(): bool
    {
        return $this->status?->canBeCancelled() ?? false;
    }

    /**
     * Vérifie si le retrait est en cours de traitement
     */
    public function isProcessing(): bool
    {
        return $this->status?->isProcessing() ?? false;
    }

    /**
     * Marque le retrait comme en traitement
     */
    public function markAsProcessing(): void
    {
        $this->update(['status' => PayoutStatus::PROCESSING->value]);
    }

    /**
     * Marque le retrait comme terminé
     */
    public function markAsCompleted(?string $providerPayoutId = null): void
    {
        $this->update([
            'status' => PayoutStatus::COMPLETED->value,
            'provider_payout_id' => $providerPayoutId ?? $this->provider_payout_id,
            'processed_at' => now(),
        ]);
    }

    /**
     * Marque le retrait comme échoué
     */
    public function markAsFailed(string $reason): void
    {
        $this->update([
            'status' => PayoutStatus::FAILED->value,
            'failure_reason' => $reason,
        ]);
    }

    /**
     * Annule le retrait
     */
    public function cancel(): void
    {
        if (! $this->canBeCancelled()) {
            throw new \InvalidArgumentException('Ce retrait ne peut pas être annulé.');
        }

        $this->update([
            'status' => PayoutStatus::CANCELLED->value,
            'cancelled_at' => now(),
        ]);
    }

    /**
     * Scope : Filtrer les retraits en attente
     */
    public function scopePending($query)
    {
        return $query->where('status', PayoutStatus::PENDING->value);
    }

    /**
     * Scope : Filtrer les retraits en traitement
     */
    public function scopeProcessing($query)
    {
        return $query->where('status', PayoutStatus::PROCESSING->value);
    }

    /**
     * Scope : Filtrer les retraits terminés
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', PayoutStatus::COMPLETED->value);
    }

    /**
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Scope : Filtrer par méthode
     */
    public function scopeByMethod($query, string $method)
    {
        return $query->where('payout_method', $method);
    }

    /**
     * Scope : Filtrer par période
     */
    public function scopeBetweenDates($query, string $start, string $end)
    {
        return $query->whereBetween('created_at', [$start, $end]);
    }
}
