<?php

/**
 * Service de gestion des clés API
 * Gère la création, la rotation et la révocation des clés API
 */

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Repositories\ApiKeyRepository;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\ApiKeyEnvironment;
use App\Shared\Enums\ApiKeyStatus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ApiKeyService
{
    /**
     * Préfixes des clés API
     */
    private const PREFIX_PUBLIC_TEST = 'pk_test_';

    private const PREFIX_PUBLIC_LIVE = 'pk_live_';

    private const PREFIX_SECRET_TEST = 'sk_test_';

    private const PREFIX_SECRET_LIVE = 'sk_live_';

    public function __construct(
        private readonly ApiKeyRepository $apiKeyRepository
    ) {}

    /**
     * Crée une nouvelle clé API pour une entreprise
     */
    public function createApiKey(Company $company, array $data): array
    {
        $environment = $data['environment'] ?? ApiKeyEnvironment::SANDBOX->value;
        $isProduction = $environment === ApiKeyEnvironment::PRODUCTION->value;

        // Générer les clés
        $publicKey = $this->generatePublicKey($isProduction);
        $secretKey = $this->generateSecretKey($isProduction);

        // Vérifier l'unicité de la clé publique
        while ($this->apiKeyRepository->publicKeyExists($publicKey)) {
            $publicKey = $this->generatePublicKey($isProduction);
        }

        // Créer la clé API
        $apiKey = $this->apiKeyRepository->create([
            'company_id' => $company->id,
            'name' => $data['name'] ?? 'Clé API par défaut',
            'public_key' => $publicKey,
            'secret_hash' => bcrypt($secretKey),
            'secret_last_four' => substr($secretKey, -4),
            'environment' => $environment,
            'status' => ApiKeyStatus::ACTIVE->value,
            'ip_whitelist' => $data['ip_whitelist'] ?? null,
            'permissions' => $data['permissions'] ?? ['*'],
            'rate_limit' => $data['rate_limit'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
        ]);

        // Retourner les clés (le secret n'est affiché qu'une seule fois)
        return [
            'api_key' => $apiKey,
            'public_key' => $publicKey,
            'secret_key' => $secretKey, // À afficher une seule fois
        ];
    }

    /**
     * Génère une clé publique
     */
    private function generatePublicKey(bool $isProduction): string
    {
        $prefix = $isProduction ? self::PREFIX_PUBLIC_LIVE : self::PREFIX_PUBLIC_TEST;

        return $prefix.Str::random(32);
    }

    /**
     * Génère une clé secrète
     */
    private function generateSecretKey(bool $isProduction): string
    {
        $prefix = $isProduction ? self::PREFIX_SECRET_LIVE : self::PREFIX_SECRET_TEST;

        return $prefix.Str::random(48);
    }

    /**
     * Effectue une rotation de clé API
     */
    public function rotateApiKey(ApiKey $apiKey): array
    {
        // Vérifier que la clé est active
        if (! $apiKey->isActive()) {
            throw new \InvalidArgumentException('La clé API doit être active pour effectuer une rotation.');
        }

        $isProduction = $apiKey->environment === ApiKeyEnvironment::PRODUCTION->value;

        // Générer une nouvelle clé secrète
        $newSecretKey = $this->generateSecretKey($isProduction);

        // Nouvelle paire de clés : la clé publique est UNIQUE en base, elle doit donc
        // être régénérée (conserver l'ancienne violait la contrainte et cassait la rotation).
        $newPublicKey = $this->generatePublicKey($isProduction);
        while ($this->apiKeyRepository->publicKeyExists($newPublicKey)) {
            $newPublicKey = $this->generatePublicKey($isProduction);
        }

        // Effectuer la rotation
        $newApiKey = $apiKey->rotate(
            bcrypt($newSecretKey),
            substr($newSecretKey, -4),
            $newPublicKey,
        );

        return [
            'api_key' => $newApiKey,
            'public_key' => $newApiKey->public_key,
            'secret_key' => $newSecretKey, // À afficher une seule fois
        ];
    }

    /**
     * Valide une clé API
     */
    public function validateApiKey(string $publicKey, string $secretKey, ?string $ip = null): ?ApiKey
    {
        $apiKey = $this->apiKeyRepository->findByPublicKey($publicKey);

        if (! $apiKey) {
            // Coût bcrypt comparable même pour une clé publique inconnue (anti-sondage temporel).
            Hash::check($secretKey, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

            return null;
        }

        if (! $apiKey->isActive()) {
            return null;
        }

        // Vérifier le secret avant tout autre rejet afin de garder un coût constant.
        $secretValid = Hash::check($secretKey, $apiKey->secret_hash);

        if (! $secretValid || ! $apiKey->matchesKeyPair($publicKey, $secretKey)) {
            return null;
        }

        if ($ip && ! $apiKey->isIpAllowed($ip)) {
            return null;
        }

        // Une entreprise suspendue ou inactive ne peut plus utiliser ses clés API.
        $company = Company::withoutTenancy()->find($apiKey->company_id);
        if (! $company || $company->status->isBlocking()) {
            return null;
        }

        $apiKey->setRelation('company', $company);
        $apiKey->markAsUsed();

        return $apiKey;
    }

    /**
     * Révoke une clé API
     */
    public function revokeApiKey(ApiKey $apiKey): void
    {
        $apiKey->revoke();
    }

    /**
     * Liste les clés API d'une entreprise
     */
    public function listApiKeysForCompany(Company $company, int $perPage = 15)
    {
        return $this->apiKeyRepository->paginateForCompany($company->id, $perPage);
    }
}
