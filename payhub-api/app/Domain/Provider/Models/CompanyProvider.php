<?php

/**
 * Modèle représentant la configuration d'un fournisseur pour une entreprise
 * Permet à une entreprise de configurer un fournisseur avec ses propres identifiants
 */

namespace App\Domain\Provider\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\ProviderHealthStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Database\Factories\CompanyProviderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompanyProvider extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'provider_id',
        'credentials',
        'mode',
        'status',
        'priority',
        'is_default',
        'fallback_priority',
        'last_health_check',
        'health_status',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'credentials' => 'encrypted:array',
        'mode' => 'string',
        'status' => 'string',
        'is_default' => 'boolean',
        'last_health_check' => 'datetime',
        'health_status' => ProviderHealthStatus::class,
        'priority' => 'integer',
        'fallback_priority' => 'integer',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'credentials',
    ];

    /**
     * Relation : La configuration appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : La configuration appartient à un fournisseur
     *
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Relation : La configuration a des identifiants détaillés
     *
     * @return HasOne<ProviderCredential, $this>
     */
    public function credentialsDetail(): HasOne
    {
        return $this->hasOne(ProviderCredential::class);
    }

    /**
     * Vérifie si la configuration est active
     */
    public function isActive(): bool
    {
        return $this->status === 'active' && $this->provider?->canProcessPayments();
    }

    /**
     * Vérifie si le fournisseur est disponible
     */
    public function isAvailable(): bool
    {
        return $this->health_status?->isAvailable() ?? false;
    }

    /**
     * Identifiants déchiffrés unifiés : `credentials` (JSON chiffré) enrichis des champs
     * structurés de `ProviderCredential` lorsqu'ils sont renseignés.
     *
     * @return array<string, mixed>
     */
    public function resolvedCredentials(): array
    {
        $credentials = is_array($this->credentials) ? $this->credentials : [];

        if ($this->relationLoaded('credentialsDetail')) {
            $detail = $this->getRelation('credentialsDetail');
        } else {
            $detail = ProviderCredential::withoutTenancy()
                ->where('company_provider_id', $this->id)
                ->first();
            $this->setRelation('credentialsDetail', $detail);
        }

        if ($detail instanceof ProviderCredential) {
            return array_merge($credentials, $detail->toCredentialArray());
        }

        return $credentials;
    }

    /**
     * Récupère une valeur de configuration déchiffrée (CompanyProvider + ProviderCredential).
     */
    public function getCredential(string $key, $default = null)
    {
        return $this->resolvedCredentials()[$key] ?? $default;
    }

    /**
     * Met à jour la configuration chiffrée et synchronise ProviderCredential.
     */
    public function updateCredentials(array $credentials): void
    {
        $this->update(['credentials' => $credentials]);
        $this->syncCredentialDetail($credentials);
        $this->unsetRelation('credentialsDetail');
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function syncCredentialDetail(array $credentials): void
    {
        $structured = array_intersect_key($credentials, array_flip([
            'client_id', 'client_secret', 'api_key', 'api_secret', 'webhook_secret', 'merchant_id',
        ]));

        if ($structured === []) {
            return;
        }

        ProviderCredential::withoutTenancy()->updateOrCreate(
            ['company_provider_id' => $this->id],
            $structured,
        );
    }

    /**
     * Met à jour le statut de santé
     */
    public function updateHealthStatus(ProviderHealthStatus $status): void
    {
        $this->update([
            'health_status' => $status,
            'last_health_check' => now(),
        ]);
    }

    /**
     * Récupère le statut de santé label
     */
    public function getHealthStatusLabelAttribute(): string
    {
        return $this->health_status?->label() ?? $this->health_status;
    }

    /**
     * Scope : Filtrer les configurations actives
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope : Filtrer par défaut
     */
    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    /**
     * Scope : Filtrer par priorité
     */
    public function scopeOrderedByPriority($query)
    {
        return $query->orderBy('priority', 'asc');
    }

    /**
     * Scope : Filtrer les fournisseurs disponibles
     */
    public function scopeAvailable($query)
    {
        return $query->whereIn('health_status', [
            ProviderHealthStatus::HEALTHY->value,
            ProviderHealthStatus::DEGRADED->value,
        ]);
    }

    /**
     * Résout la factory associée (modèles hors App\Models).
     */
    protected static function newFactory(): CompanyProviderFactory
    {
        return CompanyProviderFactory::new();
    }
}
