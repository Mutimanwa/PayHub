<?php

/**
 * Service de gestion des tokens
 * Gère la création, la validation et la révocation des tokens d'authentification
 */

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\RefreshToken;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Str;

class TokenService
{
    /**
     * Durée de validité des tokens (en minutes)
     */
    private const TOKEN_EXPIRATION = 60 * 24; // 24 heures

    /**
     * Durée de validité des refresh tokens (en jours)
     */
    private const REFRESH_TOKEN_EXPIRATION = 30; // 30 jours

    /**
     * Crée un token d'authentification pour un utilisateur
     */
    public function createToken(User $user, string $deviceName = 'default'): array
    {
        // Créer un token Sanctum
        $token = $user->createToken($deviceName, ['*'], now()->addMinutes(self::TOKEN_EXPIRATION));

        // Créer un refresh token
        $refreshToken = $this->createRefreshToken($user);

        return [
            'access_token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => self::TOKEN_EXPIRATION * 60,
            'refresh_token' => $refreshToken,
            'refresh_token_expires_in' => self::REFRESH_TOKEN_EXPIRATION * 24 * 60 * 60,
        ];
    }

    /**
     * Génère un refresh token opaque : seul son empreinte SHA-256 est persistée,
     * la valeur en clair est retournée une seule fois au client.
     */
    private function createRefreshToken(User $user): string
    {
        $plainToken = Str::random(64);

        RefreshToken::create([
            'user_id' => $user->id,
            'token' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays(self::REFRESH_TOKEN_EXPIRATION),
            'revoked' => false,
        ]);

        return $plainToken;
    }

    /**
     * Rafraîchit un token d'authentification
     */
    public function refreshToken(string $refreshToken, string $deviceName = 'default'): array
    {
        $hashedToken = hash('sha256', $refreshToken);

        $refreshTokenModel = RefreshToken::where('token', $hashedToken)
            ->where('revoked', false)
            ->first();

        if (! $refreshTokenModel) {
            throw new \InvalidArgumentException('Le refresh token est invalide.');
        }

        if (! $refreshTokenModel->isValid()) {
            throw new \InvalidArgumentException('Le refresh token a expiré ou a été révoqué.');
        }

        // Récupérer l'utilisateur
        $user = $refreshTokenModel->user;

        if (! $user) {
            throw new \InvalidArgumentException('Utilisateur non trouvé.');
        }

        // Révoquer l'ancien refresh token
        $refreshTokenModel->revoke();

        // Créer un nouveau token
        return $this->createToken($user, $deviceName);
    }

    /**
     * Révoque tous les tokens d'un utilisateur
     */
    public function revokeAllTokens(User $user): void
    {
        // Révoquer les tokens Sanctum
        $user->tokens()->delete();

        // Révoquer les refresh tokens
        RefreshToken::where('user_id', $user->id)->update(['revoked' => true]);
    }

    /**
     * Révoque un token spécifique
     */
    public function revokeToken(User $user, string $tokenId): void
    {
        $user->tokens()->where('id', $tokenId)->delete();
    }
}
