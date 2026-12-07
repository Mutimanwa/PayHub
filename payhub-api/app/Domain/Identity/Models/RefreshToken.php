<?php

/**
 * Modèle représentant un token de rafraîchissement
 * Permet de renouveler un token d'authentification sans re-connexion
 */

namespace App\Domain\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefreshToken extends Model
{
    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'user_id',
        'token',
        'expires_at',
        'revoked',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'token',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'created_at' => 'datetime',
        'expires_at' => 'datetime',
        'revoked' => 'boolean',
    ];

    /**
     * Indique si le modèle a des timestamps
     */
    public $timestamps = false;

    /**
     * Relation : Un token appartient à un utilisateur
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Vérifie si le token est valide (non révoqué et non expiré)
     */
    public function isValid(): bool
    {
        return ! $this->revoked && $this->expires_at->isFuture();
    }

    /**
     * Révoque le token
     */
    public function revoke(): void
    {
        $this->update(['revoked' => true]);
    }
}
