<?php

/**
 * Modèle représentant une méthode de paiement configurée
 * Exemple: Orange Money, Visa, Mastercard, etc.
 */

namespace App\Domain\Payment\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\PaymentMethodType;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentMethod extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'name',
        'code',
        'type',
        'is_active',
        'config',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'type' => PaymentMethodType::class,
        'is_active' => 'boolean',
        'config' => 'array',
    ];

    /**
     * Relation : La méthode appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Raccourci pour obtenir le type label
     */
    public function getTypeLabelAttribute(): string
    {
        return $this->type?->label() ?? $this->type;
    }

    /**
     * Vérifie si la méthode nécessite une redirection
     */
    public function requiresRedirect(): bool
    {
        return $this->type?->requiresRedirect() ?? false;
    }

    /**
     * Récupère une valeur de configuration
     */
    public function getConfig(string $key, $default = null)
    {
        return $this->config[$key] ?? $default;
    }

    /**
     * Scope : Filtrer les méthodes actives
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope : Filtrer par type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope : Filtrer par code
     */
    public function scopeByCode($query, string $code)
    {
        return $query->where('code', $code);
    }

    public function tenancyIncludesGlobalRecords(): bool
    {
        return true;
    }
}
