<?php

/**
 * Modèle représentant les identifiants d'un fournisseur pour une entreprise
 * Stocke les clés API, secrets, etc.
 */

namespace App\Domain\Provider\Models;

use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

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
        'api_key',
        'client_secret',
        'api_secret',
        'webhook_secret',
        'additional_config',
    ];

    /**
     * Chiffre la clé API à l'écriture (ex. `sk_test_…` Stripe) tout en restant capable
     * de lire d'éventuelles lignes historiques stockées en clair avant M3.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function apiKey(): Attribute
    {
        return Attribute::make(
            get: static function (?string $value): ?string {
                if ($value === null || $value === '' || ! str_starts_with($value, 'eyJpdiI6')) {
                    return $value;
                }

                try {
                    $decrypted = Crypt::decryptString($value);

                    return is_string($decrypted) ? $decrypted : null;
                } catch (DecryptException) {
                    return null;
                }
            },
            set: static fn (?string $value): ?string => ($value === null || $value === '')
                ? $value
                : Crypt::encryptString($value),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toCredentialArray(): array
    {
        $data = is_array($this->additional_config) ? $this->additional_config : [];

        foreach (['client_id', 'client_secret', 'api_key', 'api_secret', 'webhook_secret', 'merchant_id'] as $field) {
            $value = $this->getAttribute($field);
            if (is_string($value) && $value !== '') {
                $data[$field] = $value;
            }
        }

        return $data;
    }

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
