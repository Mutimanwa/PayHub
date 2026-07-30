<?php

/**
 * Service du portail développeur
 */
namespace App\Domain\Developer\Services;

use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Developer\Repositories\DeveloperRepository;
use App\Domain\Merchant\Models\Company;
use Illuminate\Validation\ValidationException;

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
            'base_url' => config('app.url') . '/api/' . $version,
            'authentication' => [
                'type' => 'Bearer Token',
                'header' => 'Authorization: Bearer {token}',
                'description' => 'Utilisez le token obtenu lors de la connexion',
            ],
            'rate_limits' => [
                'default' => '100 requêtes par minute',
                'enterprise' => '2000 requêtes par minute',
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
                'payment.succeeded' => 'Paiement réussi',
                'payment.failed' => 'Paiement échoué',
                'payment.refunded' => 'Paiement remboursé',
                'refund.succeeded' => 'Remboursement réussi',
                'refund.failed' => 'Remboursement échoué',
            ],
            'headers' => [
                'X-Webhook-Signature' => 'Signature HMAC du payload',
                'X-Webhook-Event' => 'Type d\'événement',
                'X-Webhook-Delivery' => 'ID de livraison unique',
            ],
            'security' => [
                'type' => 'HMAC-SHA256',
                'secret' => 'Configuré dans l\'endpoint webhook',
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