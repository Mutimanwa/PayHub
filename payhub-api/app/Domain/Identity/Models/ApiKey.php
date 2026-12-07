<?php

/**
 * Modèle représentant une clé API
 * Une clé API permet à une entreprise d'authentifier ses requêtes
 */

namespace App\Domain\Identity\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\ApiKeyEnvironment;
use App\Shared\Enums\ApiKeyStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Database\Factories\ApiKeyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ApiKey extends Model
{
    use BelongsToCompany, HasFactory, SoftDeletes;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'name',
        'public_key',
        'secret_hash',
        'secret_last_four',
        'environment',
        'status',
        'last_used_at',
        'last_rotated_at',
        'rotated_from_id',
        'ip_whitelist',
        'permissions',
        'rate_limit',
        'expires_at',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'secret_hash',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'ip_whitelist' => 'array',
        'permissions' => 'array',
        'last_used_at' => 'datetime',
        'last_rotated_at' => 'datetime',
        'expires_at' => 'datetime',
        'rate_limit' => 'integer',
    ];

    /**
     * Relation : Une clé API appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : Une clé API peut avoir été créée à partir d'une autre (rotation)
     *
     * @return BelongsTo<ApiKey, $this>
     */
    public function rotatedFrom(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'rotated_from_id');
    }

    /**
     * Vérifie si la clé API est active
     */
    public function isActive(): bool
    {
        $status = ApiKeyStatus::tryFrom($this->status);

        if (! $status || ! $status->isActive()) {
            return false;
        }

        // Vérifier si la clé a expiré
        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    /**
     * Vérifie si l'IP est autorisée
     */
    public function isIpAllowed(string $ip): bool
    {
        if (empty($this->ip_whitelist)) {
            return true;
        }

        return in_array($ip, $this->ip_whitelist);
    }

    /**
     * Vérifie si la clé API possède un scope/permission donné
     */
    public function hasPermission(string $permissionName): bool
    {
        $permissions = $this->permissions ?? ['*'];

        return in_array('*', $permissions, true) || in_array($permissionName, $permissions, true);
    }

    public function hasAnyPermission(array $permissionNames): bool
    {
        foreach ($permissionNames as $permissionName) {
            if ($this->hasPermission($permissionName)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Met à jour la date de dernière utilisation (au maximum une écriture par minute)
     */
    public function markAsUsed(): void
    {
        $now = now();

        // Comparaison absolue (diffInSeconds est signé sous Carbon 3) : au plus 1 UPDATE / minute.
        if ($this->last_used_at !== null && ! $this->last_used_at->lt($now->copy()->subMinute())) {
            return;
        }

        $this->forceFill(['last_used_at' => $now]);

        // UPDATE ciblé sans déclencher les événements modèle ni dépendre d'un scope tenant.
        static::withoutTenancy()->whereKey($this->id)->update(['last_used_at' => $now]);
    }

    /**
     * Vérifie la cohérence entre les préfixes pk_/sk_ et l'environnement déclaré de la clé.
     */
    public function matchesKeyPair(string $publicKey, string $secretKey): bool
    {
        $isProduction = $this->environment === ApiKeyEnvironment::PRODUCTION->value;

        return $isProduction
            ? (str_starts_with($publicKey, 'pk_live_') && str_starts_with($secretKey, 'sk_live_'))
            : (str_starts_with($publicKey, 'pk_test_') && str_starts_with($secretKey, 'sk_test_'));
    }

    /**
     * Génère une nouvelle clé secrète pour rotation
     */
    public function rotate(string $newSecretHash, string $newSecretLastFour, ?string $newPublicKey = null): ApiKey
    {
        $newKey = $this->replicate();
        if ($newPublicKey !== null && $newPublicKey !== '') {
            $newKey->public_key = $newPublicKey;
        }
        $newKey->secret_hash = $newSecretHash;
        $newKey->secret_last_four = $newSecretLastFour;
        $newKey->last_rotated_at = now();
        $newKey->rotated_from_id = $this->id;
        $newKey->status = ApiKeyStatus::ACTIVE->value;

        // Désactiver l'ancienne clé
        $this->status = ApiKeyStatus::REVOKED->value;
        $this->save();

        $newKey->save();

        return $newKey;
    }

    /**
     * Révoke la clé API
     */
    public function revoke(): void
    {
        $this->status = ApiKeyStatus::REVOKED->value;
        $this->save();
    }

    /**
     * Retourne l'environnement label
     */
    public function getEnvironmentLabelAttribute(): string
    {
        return ApiKeyEnvironment::tryFrom($this->environment)?->label() ?? $this->environment;
    }

    /**
     * Retourne le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return ApiKeyStatus::tryFrom($this->status)?->label() ?? $this->status;
    }

    /**
     * Scope : Filtrer les clés actives
     */
    public function scopeActive($query)
    {
        return $query->where('status', ApiKeyStatus::ACTIVE->value);
    }

    /**
     * Scope : Filtrer par environnement
     */
    public function scopeEnvironment($query, string $environment)
    {
        return $query->where('environment', $environment);
    }

    /**
     * Scope : Filtrer les clés non expirées
     */
    public function scopeNotExpired($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('expires_at')
                ->orWhere('expires_at', '>', now());
        });
    }

    /**
     * Résout la factory associée (modèles hors App\Models).
     */
    protected static function newFactory(): ApiKeyFactory
    {
        return ApiKeyFactory::new();
    }
}
