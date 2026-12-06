<?php

/**
 * Modèle représentant les paramètres d'une entreprise
 */

namespace App\Domain\Merchant\Models;

use App\Domain\Provider\Models\Provider;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanySetting extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'timezone',
        'currency',
        'language',
        'webhook_url',
        'callback_url',
        'default_provider_id',
        'theme',
        'notifications_enabled',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'notifications_enabled' => 'boolean',
    ];

    /**
     * Relation : Les paramètres appartiennent à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : Les paramètres peuvent avoir un fournisseur par défaut
     *
     * @return BelongsTo<Provider, $this>
     */
    public function defaultProvider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'default_provider_id');
    }

    /**
     * Vérifie si les notifications sont activées
     */
    public function areNotificationsEnabled(): bool
    {
        return $this->notifications_enabled;
    }

    /**
     * Récupère le fuseau horaire configuré
     */
    public function getTimezone(): string
    {
        return $this->timezone ?? config('app.timezone');
    }

    /**
     * Récupère la devise configurée
     */
    public function getCurrency(): string
    {
        return $this->currency ?? 'EUR';
    }

    /**
     * Récupère la langue configurée
     */
    public function getLanguage(): string
    {
        return $this->language ?? config('app.locale');
    }
}
