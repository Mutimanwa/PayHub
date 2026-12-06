<?php

/**
 * Modèle représentant un client d'une entreprise
 * Gère les informations des clients qui effectuent des paiements
 */

namespace App\Domain\Customer\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\CustomerStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'country',
        'city',
        'address',
        'postal_code',
        'status',
        'notes',
        'metadata',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'status' => CustomerStatus::class,
        'metadata' => 'array',
    ];

    /**
     * Relation : Le client appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : Le client a plusieurs paiements
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'customer_email', 'email')
            ->where('payments.company_id', (int) $this->company_id);
    }

    /**
     * Raccourci pour obtenir le nom complet
     */
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si le client peut effectuer des paiements
     */
    public function canPay(): bool
    {
        return $this->status?->canPay() ?? false;
    }

    /**
     * Active le client
     */
    public function activate(): void
    {
        $this->update(['status' => CustomerStatus::ACTIVE->value]);
    }

    /**
     * Désactive le client
     */
    public function deactivate(): void
    {
        $this->update(['status' => CustomerStatus::INACTIVE->value]);
    }

    /**
     * Bloque le client
     */
    public function block(): void
    {
        $this->update(['status' => CustomerStatus::BLOCKED->value]);
    }

    /**
     * Récupère le nombre total de paiements du client
     */
    public function getTotalPaymentsAttribute(): int
    {
        return $this->payments()->count();
    }

    /**
     * Récupère le montant total des paiements du client
     */
    public function getTotalSpentAttribute(): int
    {
        $currency = (string) ($this->company->default_currency ?? 'EUR');

        return (int) $this->payments()
            ->where('status', 'success')
            ->where('currency', $currency)
            ->sum('amount');
    }

    /**
     * Total dépensé agrégé par devise en SQL (jamais de somme BIF + USD).
     *
     * @return array<string, int>
     */
    public function getTotalSpentByCurrencyAttribute(): array
    {
        return $this->payments()
            ->where('status', 'success')
            ->selectRaw('currency, SUM(amount) as total_minor')
            ->groupBy('currency')
            ->pluck('total_minor', 'currency')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * Récupère le dernier paiement du client
     */
    public function getLastPaymentAttribute(): ?Payment
    {
        return $this->payments()
            ->where('status', 'success')
            ->orderBy('created_at', 'desc')
            ->first();
    }

    /**
     * Scope : Filtrer les clients actifs
     */
    public function scopeActive($query)
    {
        return $query->where('status', CustomerStatus::ACTIVE->value);
    }

    /**
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Scope : Rechercher par email
     */
    public function scopeByEmail($query, string $email)
    {
        return $query->where('email', $email);
    }

    /**
     * Scope : Rechercher par téléphone
     */
    public function scopeByPhone($query, string $phone)
    {
        return $query->where('phone', $phone);
    }

    /**
     * Scope : Recherche
     */
    public function scopeSearch($query, string $search)
    {
        return $query->where('first_name', 'LIKE', "%{$search}%")
            ->orWhere('last_name', 'LIKE', "%{$search}%")
            ->orWhere('email', 'LIKE', "%{$search}%")
            ->orWhere('phone', 'LIKE', "%{$search}%");
    }

    /**
     * Résout la factory associée (modèles hors App\Models).
     */
    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }
}
