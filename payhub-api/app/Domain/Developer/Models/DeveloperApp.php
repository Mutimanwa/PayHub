<?php

/**
 * Modèle représentant une application développeur
 * Permet aux développeurs de gérer leurs applications intégrées
 */

namespace App\Domain\Developer\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\DeveloperAppStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DeveloperApp extends Model
{
    use BelongsToCompany, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'name',
        'description',
        'callback_url',
        'webhook_url',
        'status',
        'api_version',
        'metadata',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'status' => DeveloperAppStatus::class,
        'metadata' => 'array',
    ];

    /**
     * Relation : L'application appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si l'application est active
     */
    public function isActive(): bool
    {
        return $this->status === DeveloperAppStatus::ACTIVE;
    }

    /**
     * Active l'application
     */
    public function activate(): void
    {
        $this->update(['status' => DeveloperAppStatus::ACTIVE->value]);
    }

    /**
     * Désactive l'application
     */
    public function deactivate(): void
    {
        $this->update(['status' => DeveloperAppStatus::INACTIVE->value]);
    }

    /**
     * Bloque l'application
     */
    public function block(): void
    {
        $this->update(['status' => DeveloperAppStatus::BLOCKED->value]);
    }

    /**
     * Scope : Filtrer les applications actives
     */
    public function scopeActive($query)
    {
        return $query->where('status', DeveloperAppStatus::ACTIVE->value);
    }

    /**
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }
}
