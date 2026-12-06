<?php

/**
 * Modèle représentant une entreprise (Merchant)
 * C'est le cœur du système multi-tenant
 */

namespace App\Domain\Merchant\Models;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\User;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Shared\Enums\CompanyStatus;
use App\Shared\Tenancy\BelongsToCompany;
use App\Shared\Traits\HasStatus;
use App\Shared\Traits\HasUuid;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class Company extends Model
{
    use BelongsToCompany, HasFactory, HasStatus, HasUuid, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'uuid',
        'name',
        'email',
        'phone',
        'country',
        'website',
        'logo',
        'default_currency',
        'timezone',
        'tax_number',
        'address',
        'city',
        'postal_code',
        'status',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'deleted_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'status' => CompanyStatus::class,
    ];

    /**
     * Relation : Une entreprise a plusieurs utilisateurs
     *
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Relation : Une entreprise a plusieurs clés API
     *
     * @return HasMany<ApiKey, $this>
     */
    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    /**
     * Relation : Une entreprise a plusieurs paiements
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Relation : Une entreprise a plusieurs wallets
     *
     * @return HasMany<Wallet, $this>
     */
    public function wallets(): HasMany
    {
        return $this->hasMany(Wallet::class);
    }

    /**
     * Relation : Une entreprise a plusieurs fournisseurs configurés
     *
     * @return HasMany<CompanyProvider, $this>
     */
    public function companyProviders(): HasMany
    {
        return $this->hasMany(CompanyProvider::class);
    }

    /**
     * Relation : Une entreprise a un paramétrage
     *
     * @return HasOne<CompanySetting, $this>
     */
    public function settings(): HasOne
    {
        return $this->hasOne(CompanySetting::class);
    }

    /**
     * Relation : Une entreprise a plusieurs endpoints webhook
     *
     * @return HasMany<MerchantWebhookEndpoint, $this>
     */
    public function webhookEndpoints(): HasMany
    {
        return $this->hasMany(MerchantWebhookEndpoint::class);
    }

    /**
     * Relation : Une entreprise a plusieurs utilisateurs avec rôle
     *
     * @return HasMany<CompanyUser, $this>
     */
    public function companyUsers(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si l'entreprise peut traiter des paiements
     */
    public function canProcessPayments(): bool
    {
        return $this->status?->canProcessPayments() ?? false;
    }

    /**
     * Vérifie si l'entreprise est dans un état bloquant
     */
    public function isBlocking(): bool
    {
        return $this->status?->isBlocking() ?? true;
    }

    /**
     * Vérifie si l'entreprise est suspendue
     */
    public function isSuspended(): bool
    {
        return $this->status === CompanyStatus::SUSPENDED;
    }

    /**
     * Récupère le wallet par défaut de l'entreprise
     */
    public function getDefaultWallet(): ?Wallet
    {
        return $this->wallets()
            ->where('currency', $this->default_currency)
            ->first();
    }

    /**
     * Récupère les fournisseurs actifs de l'entreprise
     */
    public function getActiveProviders(): Collection
    {
        return $this->companyProviders()
            ->where('status', 'active')
            ->with('provider')
            ->get();
    }

    /**
     * Récupère le fournisseur par défaut de l'entreprise
     */
    public function getDefaultProvider(): ?CompanyProvider
    {
        return $this->companyProviders()
            ->where('is_default', true)
            ->where('status', 'active')
            ->first();
    }

    /**
     * Scope : Filtrer les entreprises par pays
     */
    public function scopeByCountry($query, string $country)
    {
        return $query->where('country', $country);
    }

    /**
     * Scope : Rechercher par nom
     */
    public function scopeSearch($query, string $search)
    {
        return $query->where('name', 'LIKE', "%{$search}%")
            ->orWhere('email', 'LIKE', "%{$search}%");
    }

    /**
     * Résout la factory associée (modèles hors App\Models).
     */
    /**
     * Liaisons utilisateurs ↔ entreprise avec leur rôle local.
     *
     * @return HasMany<CompanyUser, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyUser::class);
    }

    public function tenancySelfScoped(): bool
    {
        return true;
    }

    protected static function newFactory(): CompanyFactory
    {
        return CompanyFactory::new();
    }
}
