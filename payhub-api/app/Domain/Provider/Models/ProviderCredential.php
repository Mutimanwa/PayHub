<?php

/**
 * Modèle représentant les identifiants d'un fournisseur pour une entreprise
 * Stocke les clés API, secrets, etc.
 */

namespace App\Domain\Provider\Models;

use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderCredential extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_provider_id',
        'client_id',
        'client_secret',
        'api_key',
        'api_secret',
        'webhook_secret',
        'merchant_id',
        'additional_config',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'additional_config' => 'encrypted:array',
        'client_secret' => 'encrypted',
        'api_secret' => 'encrypted',
        'webhook_secret' => 'encrypted',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'client_secret',
        'api_secret',
        'webhook_secret',
    ];

    /**
     * Relation : Les identifiants appartiennent à une configuration
     *
     * @return BelongsTo<CompanyProvider, $this>
     */
    public function companyProvider(): BelongsTo
    {
        return $this->belongsTo(CompanyProvider::class);
    }

    /**
     * Récupère une valeur de configuration additionnelle
     */
    public function getAdditionalConfig(string $key, $default = null)
    {
        return $this->additional_config[$key] ?? $default;
    }

    /**
     * Met à jour la configuration additionnelle
     */
    public function updateAdditionalConfig(array $config): void
    {
        $this->update(['additional_config' => array_merge(
            $this->additional_config ?? [],
            $config
        )]);
    }

    /**
     * Vérifie si les identifiants sont complets
     */
    public function isComplete(): bool
    {
        // Vérifier les champs requis selon le fournisseur
        $required = ['client_id', 'client_secret', 'api_key'];

        foreach ($required as $field) {
            if (empty($this->$field)) {
                return false;
            }
        }

        return true;
    }

    public function tenancyRelationPath(): ?string
    {
        return 'companyProvider';
    }
}
