<?php

/**
 * Modèle pour le cache des rapports
 * Optimise la génération des rapports fréquents
 */

namespace App\Domain\Reporting\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Tenancy\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Carbon|null $period_start
 * @property-read Carbon|null $period_end
 */
class ReportCache extends Model
{
    use BelongsToCompany;

    protected $table = 'report_cache';

    public $timestamps = false;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'report_type',
        'period_start',
        'period_end',
        'data',
        'generated_at',
        'expires_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'data' => 'array',
        'generated_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * Relation : Le cache appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Stocke les bornes au format SQL DATE (Y-m-d) quelle que soit l'entrée.
     */
    protected function periodStart(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn ($value) => $value === null ? null : Carbon::parse($value)->toDateString(),
        );
    }

    protected function periodEnd(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn ($value) => $value === null ? null : Carbon::parse($value)->toDateString(),
        );
    }

    /**
     * Vérifie si le cache est valide
     */
    public function isValid(): bool
    {
        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    /**
     * Scope : Filtrer par période
     */
    public function scopeForPeriod($query, string $start, string $end)
    {
        return $query->where('period_start', Carbon::parse($start)->toDateString())
            ->where('period_end', Carbon::parse($end)->toDateString());
    }

    /**
     * Scope : Filtrer par type
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('report_type', $type);
    }

    /**
     * Scope : Filtrer les caches valides
     */
    public function scopeValid($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('expires_at')
                ->orWhere('expires_at', '>', now());
        });
    }
}
