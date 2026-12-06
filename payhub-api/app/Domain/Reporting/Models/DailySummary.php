<?php

/**
 * Modèle pour les résumés journaliers
 * Agrège les données quotidiennes pour des performances optimales
 */

namespace App\Domain\Reporting\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Support\DateRange;
use App\Shared\Tenancy\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Carbon|null $date
 */
class DailySummary extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'date',
        'total_payments',
        'total_amount',
        'total_fees',
        'total_refunds',
        'refund_amount',
        'success_rate',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'total_payments' => 'integer',
        'total_amount' => 'decimal:2',
        'total_fees' => 'decimal:2',
        'total_refunds' => 'integer',
        'refund_amount' => 'decimal:2',
        'success_rate' => 'decimal:2',
    ];

    /**
     * Relation : Le résumé appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn ($value) => $value === null ? null : Carbon::parse($value)->toDateString(),
        );
    }

    /**
     * Scope : Filtrer par période
     */
    public function scopeBetweenDates($query, string $start, string $end)
    {
        return $query->whereBetween('date', DateRange::dates($start, $end));
    }

    /**
     * Scope : Filtrer par mois
     */
    public function scopeForMonth($query, int $year, int $month)
    {
        return $query->whereYear('date', $year)->whereMonth('date', $month);
    }

    /**
     * Récupère le total cumulé
     */
    public function getCumulativeTotalAttribute(): float
    {
        return (float) $this->total_amount - (float) $this->refund_amount;
    }

    /**
     * Récupère le taux de réussite formaté
     */
    public function getSuccessRateFormattedAttribute(): string
    {
        return $this->success_rate.'%';
    }
}
