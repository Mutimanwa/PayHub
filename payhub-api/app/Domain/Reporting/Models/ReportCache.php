<?php

/**
 * Modèle pour le cache des rapports
 * Optimise la génération des rapports fréquents
 */
namespace App\Domain\Reporting\Models;

use App\Domain\Merchant\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportCache extends Model
{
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
        'period_start' => 'date',
        'period_end' => 'date',
        'generated_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * Relation : Le cache appartient à une entreprise
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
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
        return $query->where('period_start', $start)
            ->where('period_end', $end);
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