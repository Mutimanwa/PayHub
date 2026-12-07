<?php

/**
 * Service du portail développeur
 */

namespace App\Domain\Developer\Services;

use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Developer\Repositories\DeveloperRepository;
use App\Domain\Merchant\Models\Company;

class DeveloperService
{
    public function __construct(
        private readonly DeveloperRepository $developerRepository
    ) {}

    /**
     * Crée une nouvelle application développeur
     */
    public function createApp(Company $company, array $data): DeveloperApp
    {
        $data['company_id'] = $company->id;
        $data['status'] = $data['status'] ?? 'active';
        $data['api_version'] = $data['api_version'] ?? 'v1';

        return $this->developerRepository->create($data);
    }

    /**
     * Met à jour une application
     */
    public function updateApp(DeveloperApp $app, array $data): DeveloperApp
    {
        return $this->developerRepository->update($app, $data);
    }

    /**
     * Active une application
     */
    public function activateApp(DeveloperApp $app): void
    {
        $app->activate();
    }

    /**
     * Désactive une application
     */
    public function deactivateApp(DeveloperApp $app): void
    {
        $app->deactivate();
    }

    /**
     * Bloque une application
     */
    public function blockApp(DeveloperApp $app): void
    {
        $app->block();
    }

    /**
     * Récupère la documentation API
     */
    public function getApiDocumentation(string $version = 'v1'): array
    {
        return [
            'version' => $version,
            'base_url' => config('app.url').'/api/'.$version,
            'authentication' => [
                'type' => 'Clés API marchand (recommandé serveur-à-serveur) ou Bearer Token (dashboard)',
                'headers' => [
                    'X-PUBLIC-KEY' => 'pk_test_… (sandbox) ou pk_live_… (production)',
                    'X-SECRET-KEY' => 'sk_test_… ou sk_live_… — transmis une seule fois à la création de la clé',
                ],
                'bearer_header' => 'Authorization: Bearer {token}',
                'description' => 'Serveur-à-serveur : X-PUBLIC-KEY + X-SECRET-KEY. Dashboard : jeton Bearer obtenu via /auth/login.',
            ],
            'idempotency' => [
                'header' => 'Idempotency-Key: <clé unique par opération>',
                'description' => 'Obligatoire sur POST /payments et POST /refunds : même clé + même corps => même réponse (Idempotent-Replay: true) ; même clé + corps différent => 409.',
            ],
            'rate_limits' => [
                'api_key' => '100 requêtes par minute et par clé publique (configurable par clé)',
                'user' => '300 requêtes par minute et par jeton Bearer',
                'guest' => '120 requêtes par minute et par IP',
            ],
            'endpoints' => $this->getEndpointsDocumentation(),
            'webhooks' => $this->getWebhooksDocumentation(),
        ];
    }

    /**
     * Récupère la documentation des endpoints
     */
    private function getEndpointsDocumentation(): array
    {
        return [
            'auth' => [
                'login' => [
                    'method' => 'POST',
                    'path' => '/auth/login',
                    'description' => 'Authentification utilisateur',
                ],
                'logout' => [
                    'method' => 'POST',
                    'path' => '/auth/logout',
                    'description' => 'Déconnexion utilisateur',
                ],
                'register' => [
                    'method' => 'POST',
                    'path' => '/auth/register',
                    'description' => 'Inscription utilisateur',
                ],
            ],
            'payments' => [
                'create' => [
                    'method' => 'POST',
                    'path' => '/payments',
                    'description' => 'Créer un paiement',
                ],
                'list' => [
                    'method' => 'GET',
                    'path' => '/payments',
                    'description' => 'Lister les paiements',
                ],
                'show' => [
                    'method' => 'GET',
                    'path' => '/payments/{id}',
                    'description' => 'Voir un paiement',
                ],
                'cancel' => [
                    'method' => 'POST',
                    'path' => '/payments/{id}/cancel',
                    'description' => 'Annuler un paiement',
                ],
            ],
            'refunds' => [
                'create' => [
                    'method' => 'POST',
                    'path' => '/refunds',
                    'description' => 'Créer un remboursement',
                ],
            ],
            'webhooks' => [
                'create' => [
                    'method' => 'POST',
                    'path' => '/webhooks',
                    'description' => 'Créer un endpoint webhook',
                ],
                'list' => [
                    'method' => 'GET',
                    'path' => '/webhooks',
                    'description' => 'Lister les endpoints webhook',
                ],
            ],
        ];
    }

    /**
     * Récupère la documentation des webhooks
     */
    private function getWebhooksDocumentation(): array
    {
        return [
            'events' => [
                'payment.created' => 'Paiement créé / en attente de règlement',
                'payment.succeeded' => 'Paiement réussi et net crédité au wallet',
                'payment.failed' => 'Paiement échoué',
                'payment.expired' => 'Paiement expiré avant règlement',
                'payment.refunded' => 'Remboursement total ou partiel comptabilisé',
                'refund.succeeded' => 'Remboursement réussi',
                'refund.failed' => 'Remboursement échoué',
            ],
            'envelope' => [
                'id' => 'evt_<ulid> — identifiant immuable de l\'événement (dédoublonnage côté marchand)',
                'event' => 'Type d\'événement (ex. payment.succeeded)',
                'created_at' => 'Horodatage ISO-8601 UTC',
                'environment' => 'sandbox | production',
                'payment_id' => 'Identifiant PayHub du paiement concerné (si applicable)',
                'data' => 'Données métier de l\'événement (aucune clé secrète)',
            ],
            'headers' => [
                'X-PayHub-Signature' => 't=<unix_timestamp>,v1=<hmac_sha256_hex>',
                'X-PayHub-Event' => 'Type d\'événement',
                'X-PayHub-Delivery' => 'UUID de livraison (unique par endpoint et événement)',
                'User-Agent' => 'PayHub-Webhooks/1.0',
            ],
            'security' => [
                'type' => 'HMAC-SHA256 horodaté (format Stripe)',
                'signed_payload' => '"{t}.{corps_brut_exact}" — vérifier hash_hmac(\'sha256\', $t.\'.\'.$rawBody, $secret) contre v1 avec hash_equals',
                'timestamp_tolerance_seconds' => 300,
                'secret' => 'Préfixe whsec_…, chiffré au repos et retourné UNE SEULE FOIS à la création/rotation de l\'endpoint',
                'https_required_in_production' => true,
            ],
            'delivery' => [
                'success' => 'Répondre 2xx en moins de 10 secondes',
                'retry_delays_seconds' => [60, 300, 900, 3600, 21600],
                'max_attempts' => 5,
                'manual_replay' => 'POST /api/v1/webhooks/deliveries/{delivery_id_or_uuid}/retry',
            ],
        ];
    }

    /**
     * Récupère les SDK disponibles
     */
    public function getSdks(): array
    {
        return [
            'php' => [
                'name' => 'PayHub PHP SDK',
                'version' => '1.0.0',
                'install' => 'composer require payhub/php-sdk',
                'repository' => 'https://github.com/payhub/php-sdk',
            ],
            'javascript' => [
                'name' => 'PayHub JavaScript SDK',
                'version' => '1.0.0',
                'install' => 'npm install @payhub/js-sdk',
                'repository' => 'https://github.com/payhub/js-sdk',
            ],
            'python' => [
                'name' => 'PayHub Python SDK',
                'version' => '1.0.0',
                'install' => 'pip install payhub-python',
                'repository' => 'https://github.com/payhub/python-sdk',
            ],
        ];
    }

    /**
     * Récupère les statistiques des applications
     */
    public function getStats(int $companyId): array
    {
        return $this->developerRepository->getStats($companyId);
    }
}
