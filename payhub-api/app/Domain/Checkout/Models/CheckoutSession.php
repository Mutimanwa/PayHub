<?php

/**
 * Modèle représentant une session de paiement (checkout)
 * Permet de créer des liens de paiement sécurisés
 */

namespace App\Domain\Checkout\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\CheckoutStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckoutSession extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'payment_id',
        'token',
        'amount',
        'currency',
        'status',
        'expires_at',
        'success_url',
        'cancel_url',
        'customer_email',
        'customer_name',
        'customer_phone',
        'metadata',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'amount' => 'decimal:2',
        'status' => CheckoutStatus::class,
        'expires_at' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'token',
    ];

    /**
     * Relation : La session appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : La session est liée à un paiement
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
     * Vérifie si la session est valide
     */
    public function isValid(): bool
    {
        return $this->status->canBeProcessed()
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /**
     * Vérifie si la session est expirée
     */
    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Marque la session comme complétée
     */
    public function markAsCompleted(): void
    {
        $this->update(['status' => CheckoutStatus::COMPLETED->value]);
    }

    /**
     * Marque la session comme expirée
     */
    public function markAsExpired(): void
    {
        $this->update(['status' => CheckoutStatus::EXPIRED->value]);
    }

    /**
     * Marque la session comme annulée
     */
    public function markAsCancelled(): void
    {
        $this->update(['status' => CheckoutStatus::CANCELLED->value]);
    }

    /**
     * Génère l'URL de checkout
     */
    public function getCheckoutUrl(): string
    {
        return config('app.url').'/checkout/'.$this->token;
    }

    /**
     * Scope : Filtrer les sessions valides
     */
    public function scopeValid($query)
    {
        return $query->whereIn('status', [
            CheckoutStatus::CREATED->value,
            CheckoutStatus::PENDING->value,
        ])->where(function ($q) {
            $q->whereNull('expires_at')
                ->orWhere('expires_at', '>', now());
        });
    }

    /**
     * Scope : Filtrer les sessions expirées
     */
    public function scopeExpired($query)
    {
        return $query->where('expires_at', '<', now())
            ->where('status', '!=', CheckoutStatus::EXPIRED->value);
    }
}
