<?php

/**
 * Modèle représentant une intention de paiement
 * Crée un tunnel de paiement sécurisé avant la transaction finale
 */

namespace App\Domain\PaymentIntent\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\PaymentIntentStatus;
use App\Shared\Tenancy\BelongsToCompany;
use App\Shared\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PaymentIntent extends Model
{
    use BelongsToCompany, HasUuid, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'uuid',
        'company_id',
        'provider_id',
        'payment_id',
        'provider_intent_id',
        'amount',
        'currency',
        'status',
        'client_secret',
        'payment_method_types',
        'metadata',
        'expires_at',
        'confirmed_at',
        'cancelled_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'amount' => 'decimal:2',
        'status' => PaymentIntentStatus::class,
        'payment_method_types' => 'array',
        'metadata' => 'array',
        'expires_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'client_secret',
    ];

    /**
     * Relation : L'intention appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : L'intention est liée à un fournisseur
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Relation : L'intention est liée à un paiement final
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
     * Vérifie si l'intention est valide
     */
    public function isValid(): bool
    {
        return $this->status->canBeConfirmed()
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Vérifie si l'intention a expiré
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Vérifie si l'intention peut être confirmée
     */
    public function canBeConfirmed(): bool
    {
        return $this->status?->canBeConfirmed() ?? false;
    }

    /**
     * Vérifie si l'intention peut être annulée
     */
    public function canBeCancelled(): bool
    {
        return $this->status?->canBeCancelled() ?? false;
    }

    /**
     * Marque l'intention comme confirmée
     */
    public function markAsConfirmed(int $paymentId): void
    {
        $this->update([
            'status' => PaymentIntentStatus::SUCCEEDED->value,
            'payment_id' => $paymentId,
            'confirmed_at' => now(),
        ]);
    }

    /**
     * Marque l'intention comme échouée
     */
    public function markAsFailed(?string $reason = null): void
    {
        $this->update([
            'status' => PaymentIntentStatus::FAILED->value,
            'metadata' => array_merge($this->metadata ?? [], ['failure_reason' => $reason]),
        ]);
    }

    /**
     * Marque l'intention comme annulée
     */
    public function markAsCancelled(?string $reason = null): void
    {
        $this->update([
            'status' => PaymentIntentStatus::CANCELLED->value,
            'cancelled_at' => now(),
            'metadata' => array_merge($this->metadata ?? [], ['cancellation_reason' => $reason]),
        ]);
    }

    /**
     * Marque l'intention comme expirée
     */
    public function markAsExpired(): void
    {
        $this->update([
            'status' => PaymentIntentStatus::CANCELLED->value,
            'metadata' => array_merge($this->metadata ?? [], ['expired_at' => now()]),
        ]);
    }

    /**
     * Génère le secret client pour l'intention
     */
    public function generateClientSecret(): string
    {
        $this->client_secret = 'pi_secret_'.md5($this->uuid.config('app.key'));
        $this->save();

        return $this->client_secret;
    }

    /**
     * Scope : Filtrer les intentions valides
     */
    public function scopeValid($query)
    {
        return $query->whereIn('status', [
            PaymentIntentStatus::CREATED->value,
            PaymentIntentStatus::PENDING->value,
        ])->where(function ($q) {
            $q->whereNull('expires_at')
                ->orWhere('expires_at', '>', now());
        });
    }

    /**
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Scope : Filtrer par fournisseur
     */
    public function scopeForProvider($query, int $providerId)
    {
        return $query->where('provider_id', $providerId);
    }
}
