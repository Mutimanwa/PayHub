<?php

/**
 * Modèle représentant une règle de frais
 * Définit les frais appliqués pour les transactions
 */

namespace App\Domain\Fee\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeRule extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'provider_id',
        'fee_type',
        'percentage',
        'fixed_amount',
        'min_amount',
        'max_amount',
        'is_active',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'percentage' => 'decimal:2',
        'fixed_amount' => 'decimal:2',
        'min_amount' => 'decimal:2',
        'max_amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    /**
     * Relation : La règle appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : La règle appartient à un fournisseur
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Vérifie si la règle est active
     */
    public function isActive(): bool
    {
        return $this->is_active;
    }

    /**
     * Calcule les frais pour un montant donné
     */
    public function calculateFee(float $amount): array
    {
        // Appliquer le pourcentage
        $percentageFee = $amount * ($this->percentage / 100);

        // Ajouter le montant fixe
        $totalFee = $percentageFee + $this->fixed_amount;

        // Appliquer le montant minimum si défini
        if ($this->min_amount !== null && $totalFee < $this->min_amount) {
            $totalFee = $this->min_amount;
        }

        // Appliquer le montant maximum si défini
        if ($this->max_amount !== null && $totalFee > $this->max_amount) {
            $totalFee = $this->max_amount;
        }

        // Arrondir à 2 décimales
        $totalFee = round($totalFee, 2);

        return [
            'percentage_rate' => $this->percentage,
            'fixed_amount' => $this->fixed_amount,
            'percentage_fee' => round($percentageFee, 2),
            'fixed_fee' => round((float) $this->fixed_amount, 2),
            'total' => $totalFee,
            'net_amount' => round($amount - $totalFee, 2),
        ];
    }

    /**
     * Scope : Filtrer les règles actives
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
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

    /**
     * Scope : Filtrer par type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('fee_type', $type);
    }

    public function tenancyIncludesGlobalRecords(): bool
    {
        return true;
    }
}
