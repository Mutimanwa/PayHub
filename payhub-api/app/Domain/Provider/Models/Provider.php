<?php

/**
 * Modèle représentant un fournisseur de paiement
 * Exemple: Orange Money, Stripe, PayPal, etc.
 */

namespace App\Domain\Provider\Models;

use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\ProviderStatus;
use App\Shared\Enums\ProviderType;
use Database\Factories\ProviderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Provider extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'name',
        'slug',
        'type',
        'supports_refund',
        'supports_webhook',
        'supports_recurring',
        'config_schema',
        'logo_url',
        'docs_url',
        'support_email',
        'priority',
        'status',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'type' => ProviderType::class,
        'status' => ProviderStatus::class,
        'supports_refund' => 'boolean',
        'supports_webhook' => 'boolean',
        'supports_recurring' => 'boolean',
        'config_schema' => 'array',
        'priority' => 'integer',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'deleted_at',
    ];

    /**
     * Relation : Un fournisseur a plusieurs méthodes
     *
     * @return HasMany<ProviderMethod, $this>
     */
    public function methods(): HasMany
    {
        return $this->hasMany(ProviderMethod::class);
    }

    /**
     * Relation : Un fournisseur a plusieurs configurations d'entreprise
     *
     * @return HasMany<CompanyProvider, $this>
     */
    public function companyProviders(): HasMany
    {
        return $this->hasMany(CompanyProvider::class);
    }

    /**
     * Relation : Un fournisseur a plusieurs paiements
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Relation : Un fournisseur a plusieurs logs
     *
     * @return HasMany<ProviderLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(ProviderLog::class);
    }

    /**
     * Raccourci pour obtenir le type label
     */
    public function getTypeLabelAttribute(): string
    {
        return $this->type?->label() ?? $this->type;
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si le fournisseur peut traiter des paiements
     */
    public function canProcessPayments(): bool
    {
        return $this->status?->canProcessPayments() ?? false;
    }

    /**
     * Vérifie si le fournisseur supporte les remboursements
     */
    public function supportsRefund(): bool
    {
        return $this->supports_refund;
    }

    /**
     * Vérifie si le fournisseur supporte les webhooks
     */
    public function supportsWebhook(): bool
    {
        return $this->supports_webhook;
    }

    /**
     * Récupère la configuration par défaut pour ce fournisseur
     */
    public function getDefaultConfig(): array
    {
        return $this->config_schema ?? [];
    }

    /**
     * Scope : Filtrer les fournisseurs actifs
     */
    public function scopeActive($query)
    {
        return $query->where('status', ProviderStatus::ACTIVE->value);
    }

    /**
     * Scope : Filtrer par type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope : Filtrer par support de remboursement
     */
    public function scopeRefundable($query, bool $supports = true)
    {
        return $query->where('supports_refund', $supports);
    }

    /**
     * Scope : Filtrer par support de webhook
     */
    public function scopeWebhookEnabled($query, bool $supports = true)
    {
        return $query->where('supports_webhook', $supports);
    }

    /**
     * Scope : Rechercher par nom
     */
    public function scopeSearch($query, string $search)
    {
        return $query->where('name', 'LIKE', "%{$search}%")
            ->orWhere('slug', 'LIKE', "%{$search}%");
    }

    /**
     * Résout la factory associée (modèles hors App\Models).
     */
    protected static function newFactory(): ProviderFactory
    {
        return ProviderFactory::new();
    }
}
