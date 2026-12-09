<?php

/**
 * Modèle représentant une règle de frais
 * Définit les frais appliqués pour les transactions
 */

namespace App\Domain\Fee\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;
use App\Shared\Support\Currency;
use App\Shared\Support\Money;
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
        'currency',
        'payment_method',
        'percentage',
        'fixed_amount',
        'min_amount',
        'max_amount',
        'priority',
        'is_active',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'percentage' => 'decimal:4',
        'fixed_amount' => 'integer',
        'min_amount' => 'integer',
        'max_amount' => 'integer',
        'priority' => 'integer',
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
     * Calcule les frais pour un montant en unités mineures (ou VO Money).
     * Si un entier est fourni sans devise explicite, la devise de la règle s'applique.
     *
     * @return array{percentage: string, percentage_rate: string, fixed_amount: int, percentage_fee: int, fixed_fee: int, total: int, net_amount: int, currency: string, rule_id: int|null, total_formatted: string, net_amount_formatted: string}
     */
    public function calculateFee(int|Money $amount, ?string $currency = null): array
    {
        $gross = $amount instanceof Money
            ? $amount
            : Money::ofMinor($amount, Currency::normalize($currency ?? (string) ($this->currency ?? 'EUR')));

        $gross->assertCurrency((string) ($this->currency ?? $gross->currency()));

        return self::computeBreakdown(
            gross: $gross,
            percentage: (string) ($this->percentage ?? '0'),
            fixedMinor: (int) ($this->fixed_amount ?? 0),
            minMinor: $this->min_amount !== null ? (int) $this->min_amount : null,
            maxMinor: $this->max_amount !== null ? (int) $this->max_amount : null,
            ruleId: $this->exists ? (int) $this->id : null,
        );
    }

    /**
     * Décomposition exacte des frais via Money/bcmath :
     *  1. part variable arrondie demi-supérieur à l'exposant de la devise ;
     *  2. + part fixe en unités mineures ;
     *  3. bornée par [min_amount, max_amount] (plancher / plafond de frais) ;
     *  4. plafonnée au montant brut (net_amount >= 0).
     *
     * @return array{percentage: string, percentage_rate: string, fixed_amount: int, percentage_fee: int, fixed_fee: int, total: int, net_amount: int, currency: string, rule_id: int|null, total_formatted: string, net_amount_formatted: string}
     */
    public static function computeBreakdown(
        Money $gross,
        string $percentage,
        int $fixedMinor,
        ?int $minMinor,
        ?int $maxMinor,
        ?int $ruleId
    ): array {
        if ($gross->isNegative()) {
            throw new \InvalidArgumentException('Le montant brut ne peut pas être négatif.');
        }

        $currency = $gross->currency();
        $percentageFee = $gross->percentage($percentage);
        $fixedFee = Money::ofMinor(max(0, $fixedMinor), $currency);
        $total = $percentageFee->add($fixedFee);

        if ($minMinor !== null && $minMinor > 0) {
            $total = $total->max(Money::ofMinor($minMinor, $currency));
        }

        if ($maxMinor !== null && $maxMinor >= 0) {
            $total = $total->min(Money::ofMinor($maxMinor, $currency));
        }

        // Jamais de frais supérieurs au montant encaissé.
        $total = $total->min($gross);
        $net = $gross->subtract($total);
        $percentageFormatted = rtrim(rtrim(bcadd($percentage, '0', 4), '0'), '.');

        return [
            'percentage' => $percentageFormatted === '' ? '0' : $percentageFormatted,
            'percentage_rate' => $percentageFormatted === '' ? '0' : $percentageFormatted,
            'fixed_amount' => $fixedFee->minorAmount(),
            'percentage_fee' => $percentageFee->minorAmount(),
            'fixed_fee' => $fixedFee->minorAmount(),
            'total' => $total->minorAmount(),
            'net_amount' => $net->minorAmount(),
            'currency' => $currency,
            'rule_id' => $ruleId,
            'total_formatted' => $total->format(),
            'net_amount_formatted' => $net->format(),
        ];
    }

    /**
     * Scope : Filtrer par devise ISO 4217
     */
    public function scopeByCurrency($query, string $currency)
    {
        return $query->where('currency', Currency::normalize($currency));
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
