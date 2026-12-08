<?php

/**
 * Modèle principal représentant un paiement
 * C'est le cœur du système, toutes les transactions passent par ici
 */

namespace App\Domain\Payment\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;
use App\Domain\Refund\Models\Refund;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Shared\Enums\PaymentEnvironment;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Support\DateRange;
use App\Shared\Support\Money;
use App\Shared\Tenancy\BelongsToCompany;
use App\Shared\Traits\HasUuid;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use BelongsToCompany, HasFactory, HasUuid, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'uuid',
        'company_id',
        'provider_id',
        'payment_method_id',
        'reference',
        'external_reference',
        'provider_transaction_id',
        'amount',
        'fee',
        'net_amount',
        'currency',
        'environment',
        'status',
        'customer_name',
        'customer_email',
        'customer_phone',
        'idempotency_key',
        'idempotency_request_hash',
        'metadata',
        'expires_at',
        'redirect_url',
        'callback_url',
        'user_agent',
        'ip_address',
        'processing_time_ms',
        'paid_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'status' => PaymentStatus::class,
        'environment' => PaymentEnvironment::class,
        'metadata' => 'array',
        'amount' => 'integer',
        'fee' => 'integer',
        'net_amount' => 'integer',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'processing_time_ms' => 'integer',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'idempotency_key',
        'deleted_at',
    ];

    /**
     * Relation : Le paiement appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : Le paiement appartient à un fournisseur
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Relation : Le paiement utilise une méthode de paiement
     *
     * @return BelongsTo<PaymentMethod, $this>
     */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * Relation : Le paiement a plusieurs articles
     *
     * @return HasMany<PaymentItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PaymentItem::class);
    }

    /**
     * Relation : Le paiement a plusieurs métadonnées
     *
     * @return HasMany<PaymentMetadata, $this>
     */
    public function metadataItems(): HasMany
    {
        return $this->hasMany(PaymentMetadata::class);
    }

    /**
     * Relation : Le paiement a un historique de statuts
     *
     * @return HasMany<PaymentStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(PaymentStatusHistory::class);
    }

    /**
     * Relation : Le paiement a plusieurs remboursements
     *
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    /**
     * Relation : Le paiement a plusieurs transactions de wallet
     *
     * @return HasMany<WalletTransaction, $this>
     */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    /**
     * Relation : Le paiement a plusieurs splits
     *
     * @return HasMany<PaymentSplit, $this>
     */
    public function splits(): HasMany
    {
        return $this->hasMany(PaymentSplit::class);
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Raccourci pour obtenir l'environnement label
     */
    public function getEnvironmentLabelAttribute(): string
    {
        return $this->environment?->label() ?? $this->environment;
    }

    /**
     * Vérifie si le paiement est terminé
     */
    public function isFinal(): bool
    {
        return $this->status?->isFinal() ?? false;
    }

    /**
     * Vérifie si le paiement peut être remboursé
     */
    public function canBeRefunded(): bool
    {
        return $this->status?->canBeRefunded() ?? false;
    }

    /**
     * Vérifie si le paiement peut être annulé
     */
    public function canBeCancelled(): bool
    {
        return $this->status?->canBeCancelled() ?? false;
    }

    /**
     * Vérifie si le paiement est en cours de traitement
     */
    public function isProcessing(): bool
    {
        return $this->status?->isProcessing() ?? false;
    }

    /**
     * Transitionne vers un nouveau statut
     */
    public function transitionTo(PaymentStatus $newStatus, ?string $reason = null): bool
    {
        // Vérifier que la transition est valide
        if (! $this->status->canTransitionTo($newStatus)) {
            return false;
        }

        // Créer l'historique
        $this->statusHistories()->create([
            'old_status' => $this->status->value,
            'new_status' => $newStatus->value,
            'reason' => $reason,
        ]);

        // Mettre à jour le statut
        $this->status = $newStatus;

        // Si le paiement est réussi, enregistrer la date
        if ($newStatus === PaymentStatus::SUCCESS) {
            $this->paid_at = now();
        }

        $this->save();

        return true;
    }

    /**
     * Calcule le montant total des articles
     */
    public function getItemsTotalAttribute(): int
    {
        return (int) $this->items->sum('total_price');
    }

    public function amountMoney(): Money
    {
        return Money::ofMinor((int) $this->amount, (string) $this->currency);
    }

    public function feeMoney(): Money
    {
        return Money::ofMinor((int) $this->fee, (string) $this->currency);
    }

    public function netAmountMoney(): Money
    {
        return Money::ofMinor((int) $this->net_amount, (string) $this->currency);
    }

    /**
     * Vérifie si le paiement est en sandbox
     */
    public function isSandbox(): bool
    {
        return $this->environment?->isSandbox() ?? false;
    }

    /**
     * Scope : Filtrer les paiements réussis
     */
    public function scopeSuccessful($query)
    {
        return $query->where('status', PaymentStatus::SUCCESS->value);
    }

    /**
     * Scope : Filtrer les paiements en attente
     */
    public function scopePending($query)
    {
        return $query->whereIn('status', [
            PaymentStatus::CREATED->value,
            PaymentStatus::VALIDATING->value,
            PaymentStatus::PENDING->value,
            PaymentStatus::PROCESSING->value,
        ]);
    }

    /**
     * Scope : Filtrer les paiements par période
     */
    public function scopeBetweenDates($query, string $start, string $end)
    {
        return $query->whereBetween('created_at', DateRange::timestamps($start, $end));
    }

    /**
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Scope : Filtrer par référence externe
     */
    public function scopeByExternalReference($query, string $reference)
    {
        return $query->where('external_reference', $reference);
    }

    /**
     * Scope : Filtrer par client
     */
    public function scopeByCustomerEmail($query, string $email)
    {
        return $query->where('customer_email', $email);
    }

    /**
     * Scope : Filtrer par fournisseur
     */
    public function scopeByProvider($query, int $providerId)
    {
        return $query->where('provider_id', $providerId);
    }

    /**
     * Résout la factory associée (modèles hors App\Models).
     */
    protected static function newFactory(): PaymentFactory
    {
        return PaymentFactory::new();
    }
}
