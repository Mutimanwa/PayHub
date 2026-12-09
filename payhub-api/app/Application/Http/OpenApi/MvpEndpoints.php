<?php

declare(strict_types=1);

namespace App\Application\Http\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Annotations OpenAPI des endpoints du MVP PayHub (M4).
 *
 * Chaque opération décrit ici est vérifiée par `tests/Feature/OpenApiContractTest.php` :
 * - la méthode et le chemin doivent correspondre à une route réellement enregistrée ;
 * - chaque route du MVP (documentée dans `docs/Architecture des API.md`) doit être couverte.
 *
 * Conventions :
 * - les montants sont des entiers en unités mineures (`MinorAmount`) ;
 * - `X-Company-Id` sélectionne l'entreprise pour les jetons Sanctum multi-entreprises ;
 * - les réponses d'erreur normalisées sont décrites par `ErrorResponse`.
 */
final class MvpEndpoints
{
    // ─────────────────────────────────────────────────────────────────────
    // Authentification & sessions
    // ─────────────────────────────────────────────────────────────────────

    #[OA\Post(
        path: '/api/v1/auth/register',
        operationId: 'authRegister',
        summary: 'Créer un compte marchand',
        description: 'Inscription publique : le rôle attribué est toujours `merchant_owner`, aucun `role_id` ni `company_id` n\'est accepté.',
        tags: ['Authentification'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/RegisterRequest')),
        responses: [
            new OA\Response(response: 201, description: 'Compte et entreprise créés', content: new OA\JsonContent(ref: '#/components/schemas/AuthResponse')),
            new OA\Response(response: 422, description: 'Validation échouée', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function register(): void {}

    #[OA\Post(
        path: '/api/v1/auth/login',
        operationId: 'authLogin',
        summary: 'Se connecter (jeton Sanctum + refresh token)',
        tags: ['Authentification'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/LoginRequest')),
        responses: [
            new OA\Response(response: 200, description: 'Jeton d\'accès émis', content: new OA\JsonContent(ref: '#/components/schemas/AuthResponse')),
            new OA\Response(response: 401, description: 'Identifiants invalides', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validation échouée', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function login(): void {}

    #[OA\Post(
        path: '/api/v1/auth/refresh',
        operationId: 'authRefresh',
        summary: 'Rafraîchir un jeton d\'accès',
        description: 'Le refresh token est stocké haché en SHA-256 et tourné à chaque usage.',
        tags: ['Authentification'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/RefreshTokenRequest')),
        responses: [
            new OA\Response(response: 200, description: 'Nouveau jeton d\'accès', content: new OA\JsonContent(ref: '#/components/schemas/AuthResponse')),
            new OA\Response(response: 401, description: 'Refresh token expiré ou révoqué', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function refresh(): void {}

    #[OA\Post(
        path: '/api/v1/auth/logout',
        operationId: 'authLogout',
        summary: 'Se déconnecter (révoque le jeton courant)',
        tags: ['Authentification'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Déconnexion effectuée'),
            new OA\Response(response: 401, description: 'Non authentifié', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function logout(): void {}

    #[OA\Get(
        path: '/api/v1/auth/me',
        operationId: 'authMe',
        summary: 'Profil de l\'utilisateur courant',
        tags: ['Authentification'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Profil et permissions effectives'),
            new OA\Response(response: 401, description: 'Non authentifié', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function me(): void {}

    #[OA\Post(
        path: '/api/v1/auth/password/forgot',
        operationId: 'authPasswordForgot',
        summary: 'Demander une réinitialisation de mot de passe',
        tags: ['Authentification'],
        responses: [
            new OA\Response(response: 200, description: 'Demande acceptée (réponse identique quel que soit l\'e-mail)'),
            new OA\Response(response: 422, description: 'Validation échouée', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function forgotPassword(): void {}

    #[OA\Post(
        path: '/api/v1/auth/password/reset',
        operationId: 'authPasswordReset',
        summary: 'Réinitialiser le mot de passe avec un jeton',
        description: 'Tous les jetons d\'accès existants sont révoqués.',
        tags: ['Authentification'],
        responses: [
            new OA\Response(response: 200, description: 'Mot de passe réinitialisé'),
            new OA\Response(response: 422, description: 'Jeton invalide ou expiré', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function resetPassword(): void {}

    #[OA\Post(
        path: '/api/v1/auth/password/change',
        operationId: 'authPasswordChange',
        summary: 'Changer son mot de passe',
        tags: ['Authentification'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Mot de passe modifié'),
            new OA\Response(response: 422, description: 'Mot de passe actuel incorrect', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function changePassword(): void {}

    // ─────────────────────────────────────────────────────────────────────
    // Clés API
    // ─────────────────────────────────────────────────────────────────────

    #[OA\Post(
        path: '/api/v1/api-keys',
        operationId: 'apiKeysStore',
        summary: 'Créer une paire de clés API',
        description: 'La clé secrète (`sk_test_…` / `sk_live_…`) n\'est affichée qu\'une fois : seule son empreinte est stockée.',
        tags: ['Clés API'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['name', 'environment'],
            properties: [
                new OA\Property(property: 'name', type: 'string', example: 'Intégration boutique'),
                new OA\Property(property: 'environment', type: 'string', enum: ['test', 'live'], example: 'test'),
                new OA\Property(property: 'scopes', type: 'array', items: new OA\Items(type: 'string'), example: ['payments:write']),
            ]
        )),
        responses: [
            new OA\Response(response: 201, description: 'Clés créées (secret affiché une seule fois)', content: new OA\JsonContent(ref: '#/components/schemas/ApiKeyCreatedResponse')),
            new OA\Response(response: 403, description: 'Permission `create_api_keys` manquante', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validation échouée', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function apiKeysStore(): void {}

    #[OA\Get(
        path: '/api/v1/api-keys/company/{company}',
        operationId: 'apiKeysIndex',
        summary: 'Lister les clés API d\'une entreprise',
        tags: ['Clés API'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [
            new OA\Response(response: 200, description: 'Liste des clés (sans secret)'),
            new OA\Response(response: 403, description: 'Entreprise hors périmètre', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function apiKeysIndex(): void {}

    #[OA\Post(
        path: '/api/v1/api-keys/{id}/rotate',
        operationId: 'apiKeysRotate',
        summary: 'Faire tourner une clé API',
        description: 'L\'ancienne clé passe `revoked` (elle conserve sa clé publique) et la nouvelle paire porte `rotated_from_id`.',
        tags: ['Clés API'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ApiKeyIdPath')],
        responses: [
            new OA\Response(response: 200, description: 'Nouvelle paire de clés', content: new OA\JsonContent(ref: '#/components/schemas/ApiKeyCreatedResponse')),
            new OA\Response(response: 404, description: 'Clé introuvable', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function apiKeysRotate(): void {}

    #[OA\Delete(
        path: '/api/v1/api-keys/{id}',
        operationId: 'apiKeysDestroy',
        summary: 'Révoquer une clé API',
        tags: ['Clés API'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/ApiKeyIdPath')],
        responses: [
            new OA\Response(response: 200, description: 'Clé révoquée'),
            new OA\Response(response: 404, description: 'Clé introuvable', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function apiKeysDestroy(): void {}

    // ─────────────────────────────────────────────────────────────────────
    // Paiements
    // ─────────────────────────────────────────────────────────────────────

    #[OA\Post(
        path: '/api/v1/payments',
        operationId: 'paymentsStore',
        summary: 'Créer un paiement (montant entier en unités mineures)',
        description: <<<'DESC'
Idempotence stricte sur `Idempotency-Key` (ou `idempotency_key`) :
- première requête → `201 Created` ;
- même clé + même charge utile normalisée (SHA-256) → `200 OK` + en-tête `Idempotent-Replay: true` (aucun second appel PSP) ;
- même clé + charge utile différente → `409 Conflict`.
DESC,
        tags: ['Paiements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'Idempotency-Key', in: 'header', required: false, schema: new OA\Schema(type: 'string', maxLength: 255), description: 'Même clé + même charge utile → 200 + Idempotent-Replay: true ; charge différente → 409.'),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreatePaymentRequest')),
        responses: [
            new OA\Response(response: 201, description: 'Paiement créé', content: new OA\JsonContent(ref: '#/components/schemas/PaymentResponse')),
            new OA\Response(response: 200, description: 'Rejeu idempotent (en-tête Idempotent-Replay: true)', headers: [new OA\Header(header: 'Idempotent-Replay', schema: new OA\Schema(type: 'string', example: 'true'))], content: new OA\JsonContent(ref: '#/components/schemas/PaymentResponse')),
            new OA\Response(response: 409, description: 'Clé d\'idempotence réutilisée avec une autre charge utile', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Validation échouée (flottant refusé, montant < 1…)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function paymentsStore(): void {}

    #[OA\Get(
        path: '/api/v1/payments',
        operationId: 'paymentsIndex',
        summary: 'Lister les paiements du tenant courant',
        tags: ['Paiements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'X-Company-Id', in: 'header', required: false, schema: new OA\Schema(type: 'integer'), description: 'Entreprise sélectionnée (jeton Sanctum multi-entreprises).'),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['created', 'validating', 'pending', 'processing', 'success', 'failed', 'cancelled', 'expired', 'refunded', 'partially_refunded'])),
            new OA\Parameter(name: 'reference', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'amount_min', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'amount_max', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'date_from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'date_to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Page de paiements', content: new OA\JsonContent(ref: '#/components/schemas/PaymentListResponse')),
            new OA\Response(response: 401, description: 'Non authentifié', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Permission `view_payments` manquante', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function paymentsIndex(): void {}

    #[OA\Get(
        path: '/api/v1/payments/stats',
        operationId: 'paymentsStats',
        summary: 'Statistiques de paiement du tenant',
        description: 'Agrégats toujours groupés par devise (aucune somme inter-devises).',
        tags: ['Paiements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Totaux, taux de succès et répartition par statut'),
        ]
    )]
    public function paymentsStats(): void {}

    #[OA\Get(
        path: '/api/v1/payments/{payment}',
        operationId: 'paymentsShow',
        summary: 'Détail d\'un paiement',
        tags: ['Paiements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/PaymentIdPath')],
        responses: [
            new OA\Response(response: 200, description: 'Paiement', content: new OA\JsonContent(ref: '#/components/schemas/PaymentResponse')),
            new OA\Response(response: 404, description: 'Paiement introuvable (ou d\'un autre tenant)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function paymentsShow(): void {}

    #[OA\Get(
        path: '/api/v1/payments/{payment}/status',
        operationId: 'paymentsStatus',
        summary: 'Statut d\'un paiement',
        tags: ['Paiements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/PaymentIdPath')],
        responses: [
            new OA\Response(response: 200, description: 'Statut courant et historique'),
            new OA\Response(response: 404, description: 'Paiement introuvable', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function paymentsStatus(): void {}

    #[OA\Post(
        path: '/api/v1/payments/{payment}/process',
        operationId: 'paymentsProcess',
        summary: 'Initier un paiement auprès du PSP',
        description: 'Appel PSP effectué hors transaction SQL ; une issue indéterminée laisse le paiement en `processing` pour réconciliation.',
        tags: ['Paiements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/PaymentIdPath')],
        responses: [
            new OA\Response(response: 200, description: 'Paiement traité ou en cours', content: new OA\JsonContent(ref: '#/components/schemas/PaymentResponse')),
            new OA\Response(response: 422, description: 'Paiement non traitable dans son état courant', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function paymentsProcess(): void {}

    #[OA\Post(
        path: '/api/v1/payments/{payment}/cancel',
        operationId: 'paymentsCancel',
        summary: 'Annuler un paiement',
        tags: ['Paiements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/PaymentIdPath')],
        responses: [
            new OA\Response(response: 200, description: 'Paiement annulé', content: new OA\JsonContent(ref: '#/components/schemas/PaymentResponse')),
            new OA\Response(response: 422, description: 'Paiement non annulable', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function paymentsCancel(): void {}

    // ─────────────────────────────────────────────────────────────────────
    // Remboursements
    // ─────────────────────────────────────────────────────────────────────

    #[OA\Get(
        path: '/api/v1/refunds/payment/{payment}',
        operationId: 'refundsIndex',
        summary: 'Lister les remboursements d\'un paiement',
        tags: ['Remboursements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/PaymentIdPath')],
        responses: [
            new OA\Response(response: 200, description: 'Liste des remboursements'),
            new OA\Response(response: 404, description: 'Paiement introuvable', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function refundsIndex(): void {}

    #[OA\Post(
        path: '/api/v1/refunds/payment/{payment}',
        operationId: 'refundsStore',
        summary: 'Créer un remboursement partiel ou total',
        description: 'Somme des remboursements réussis/en cours bornée au montant du paiement ; solde marchand insuffisant → `422` sans appel PSP.',
        tags: ['Remboursements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/PaymentIdPath')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['amount'],
            properties: [
                new OA\Property(property: 'amount', type: 'integer', description: 'Montant en unités mineures (entier strict).', example: 5000),
                new OA\Property(property: 'reason', type: 'string', example: 'Retour client'),
            ]
        )),
        responses: [
            new OA\Response(response: 201, description: 'Remboursement créé', content: new OA\JsonContent(ref: '#/components/schemas/RefundResponse')),
            new OA\Response(response: 422, description: 'Montant supérieur au remboursable ou solde insuffisant', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function refundsStore(): void {}

    #[OA\Get(
        path: '/api/v1/refunds/payment/{payment}/{refund}',
        operationId: 'refundsShow',
        summary: 'Détail d\'un remboursement',
        tags: ['Remboursements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/PaymentIdPath'),
            new OA\Parameter(ref: '#/components/parameters/RefundIdPath'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Remboursement', content: new OA\JsonContent(ref: '#/components/schemas/RefundResponse')),
            new OA\Response(response: 404, description: 'Ressource introuvable', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function refundsShow(): void {}

    #[OA\Post(
        path: '/api/v1/refunds/payment/{payment}/{refund}/process',
        operationId: 'refundsProcess',
        summary: 'Exécuter un remboursement auprès du PSP',
        tags: ['Remboursements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/PaymentIdPath'),
            new OA\Parameter(ref: '#/components/parameters/RefundIdPath'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Remboursement exécuté ou en cours', content: new OA\JsonContent(ref: '#/components/schemas/RefundResponse')),
            new OA\Response(response: 422, description: 'Remboursement non exécutable', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function refundsProcess(): void {}

    #[OA\Post(
        path: '/api/v1/refunds/payment/{payment}/{refund}/cancel',
        operationId: 'refundsCancel',
        summary: 'Annuler un remboursement non décaissé',
        tags: ['Remboursements'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/PaymentIdPath'),
            new OA\Parameter(ref: '#/components/parameters/RefundIdPath'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Remboursement annulé', content: new OA\JsonContent(ref: '#/components/schemas/RefundResponse')),
            new OA\Response(response: 422, description: 'Remboursement déjà décaissé', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function refundsCancel(): void {}

    #[OA\Get(
        path: '/api/v1/refunds/company/{company}',
        operationId: 'refundsByCompany',
        summary: 'Lister les remboursements d\'une entreprise',
        tags: ['Remboursements'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath'), new OA\Parameter(ref: '#/components/parameters/PerPage')],
        responses: [new OA\Response(response: 200, description: 'Page de remboursements')]
    )]
    public function refundsByCompany(): void {}

    #[OA\Get(
        path: '/api/v1/refunds/company/{company}/stats',
        operationId: 'refundsStats',
        summary: 'Statistiques de remboursement',
        tags: ['Remboursements'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Volume et répartition par statut')]
    )]
    public function refundsStats(): void {}

    #[OA\Get(
        path: '/api/v1/refunds/company/{company}/monthly',
        operationId: 'refundsMonthly',
        summary: 'Remboursements par mois',
        tags: ['Remboursements'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Agrégats mensuels par devise')]
    )]
    public function refundsMonthly(): void {}

    // ─────────────────────────────────────────────────────────────────────
    // Portefeuille & grand livre
    // ─────────────────────────────────────────────────────────────────────

    #[OA\Get(
        path: '/api/v1/wallet/company/{company}',
        operationId: 'walletIndex',
        summary: 'Lister les portefeuilles d\'une entreprise',
        description: 'Un portefeuille par devise (`UNIQUE(company_id, currency)`).',
        tags: ['Portefeuille'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [
            new OA\Response(response: 200, description: 'Portefeuilles avec soldes en unités mineures'),
            new OA\Response(response: 403, description: 'Entreprise hors périmètre', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function walletIndex(): void {}

    #[OA\Post(
        path: '/api/v1/wallet/company/{company}',
        operationId: 'walletStore',
        summary: 'Créer un portefeuille',
        tags: ['Portefeuille'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['currency'],
            properties: [
                new OA\Property(property: 'currency', type: 'string', example: 'BIF'),
                new OA\Property(property: 'label', type: 'string', example: 'Encaissements BIF'),
            ]
        )),
        responses: [
            new OA\Response(response: 201, description: 'Portefeuille créé'),
            new OA\Response(response: 409, description: 'Portefeuille déjà existant pour cette devise', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function walletStore(): void {}

    #[OA\Get(
        path: '/api/v1/wallet/company/{company}/{currency}',
        operationId: 'walletShow',
        summary: 'Solde d\'un portefeuille',
        tags: ['Portefeuille'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(ref: '#/components/parameters/CurrencyPath'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Solde disponible, gelé et comptable'),
            new OA\Response(response: 404, description: 'Portefeuille introuvable', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function walletShow(): void {}

    #[OA\Get(
        path: '/api/v1/wallet/company/{company}/{currency}/transactions',
        operationId: 'walletTransactions',
        summary: 'Mouvements d\'un portefeuille',
        tags: ['Portefeuille'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(ref: '#/components/parameters/CurrencyPath'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [new OA\Response(response: 200, description: 'Page de mouvements')]
    )]
    public function walletTransactions(): void {}

    #[OA\Post(
        path: '/api/v1/wallet/company/{company}/{currency}/freeze',
        operationId: 'walletFreeze',
        summary: 'Geler des fonds',
        description: 'Le montant reste compté dans le solde mais n\'est plus disponible (`frozen_amount <= balance` garanti en base).',
        tags: ['Portefeuille'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(ref: '#/components/parameters/CurrencyPath'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Fonds gelés'),
            new OA\Response(response: 422, description: 'Solde disponible insuffisant', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function walletFreeze(): void {}

    #[OA\Post(
        path: '/api/v1/wallet/company/{company}/{currency}/unfreeze',
        operationId: 'walletUnfreeze',
        summary: 'Dégeler des fonds',
        tags: ['Portefeuille'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(ref: '#/components/parameters/CurrencyPath'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Fonds dégelés'),
            new OA\Response(response: 422, description: 'Montant supérieur aux fonds gelés', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function walletUnfreeze(): void {}

    #[OA\Get(
        path: '/api/v1/wallet/company/{company}/stats',
        operationId: 'walletStats',
        summary: 'Statistiques de portefeuille',
        tags: ['Portefeuille'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Soldes et volumes par devise')]
    )]
    public function walletStats(): void {}

    #[OA\Get(
        path: '/api/v1/ledger/company/{company}',
        operationId: 'ledgerIndex',
        summary: 'Écritures comptables d\'une entreprise',
        description: 'Grand livre en partie double : chaque `transaction_uuid` vérifie `SUM(debit) === SUM(credit)` par devise.',
        tags: ['Grand livre'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath'), new OA\Parameter(ref: '#/components/parameters/PerPage')],
        responses: [new OA\Response(response: 200, description: 'Page d\'écritures')]
    )]
    public function ledgerIndex(): void {}

    #[OA\Get(
        path: '/api/v1/ledger/company/{company}/balance',
        operationId: 'ledgerBalance',
        summary: 'Soldes comptables par compte et devise',
        tags: ['Grand livre'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Agrégats SQL `SUM(debit) - SUM(credit)` groupés par compte/devise')]
    )]
    public function ledgerBalance(): void {}

    #[OA\Post(
        path: '/api/v1/ledger/company/{company}',
        operationId: 'ledgerStore',
        summary: 'Enregistrer une écriture manuelle équilibrée',
        description: 'Un journal déséquilibré est rejeté et n\'écrit rien (`UnbalancedLedgerException`).',
        tags: ['Grand livre'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [
            new OA\Response(response: 201, description: 'Écriture enregistrée'),
            new OA\Response(response: 422, description: 'Journal déséquilibré ou compte invalide', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function ledgerStore(): void {}

    #[OA\Post(
        path: '/api/v1/ledger/company/{company}/{entry}/void',
        operationId: 'ledgerVoid',
        summary: 'Contre-passer une écriture',
        tags: ['Grand livre'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'entry', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Écriture contre-passée')]
    )]
    public function ledgerVoid(): void {}

    // ─────────────────────────────────────────────────────────────────────
    // Webhooks
    // ─────────────────────────────────────────────────────────────────────

    #[OA\Post(
        path: '/api/v1/webhooks/provider/{provider}',
        operationId: 'webhooksProvider',
        summary: 'Recevoir un webhook PSP (public, signé)',
        description: <<<'DESC'
Vérification de signature **avant toute écriture** :
- format générique `X-Webhook-Timestamp` + `X-Webhook-Signature: sha256=<hex>` sur `"{timestamp}.{corps_brut}"` (fenêtre ±300 s) ;
- Stripe `Stripe-Signature: t=<unix>,v1=<hex>`.

Idempotence `UNIQUE(provider_id, external_event_id)` : un rejeu renvoie `200` avec `duplicate: true` sans retraiter le paiement.
Réponse rapide (< 500 ms) : le traitement métier est délégué au job `ProcessProviderWebhook` (`202`).
DESC,
        tags: ['Webhooks'],
        parameters: [
            new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'fake')),
            new OA\Parameter(name: 'X-Webhook-Timestamp', in: 'header', required: false, schema: new OA\Schema(type: 'string', example: '1765000000')),
            new OA\Parameter(name: 'X-Webhook-Signature', in: 'header', required: false, schema: new OA\Schema(type: 'string', example: 'sha256=5f0c…')),
            new OA\Parameter(name: 'Stripe-Signature', in: 'header', required: false, schema: new OA\Schema(type: 'string', example: 't=1765000000,v1=5f0c…')),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'id', type: 'string', example: 'evt_fake_1'),
                new OA\Property(property: 'type', type: 'string', example: 'payment.succeeded'),
                new OA\Property(property: 'data', type: 'object'),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Événement accepté (ou rejeu détecté : `duplicate: true`)'),
            new OA\Response(response: 202, description: 'Événement mis en file pour traitement asynchrone'),
            new OA\Response(response: 401, description: 'Signature absente, invalide ou hors fenêtre de tolérance', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Entreprise suspendue ou cible hors périmètre', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function webhooksProvider(): void {}

    #[OA\Get(
        path: '/api/v1/webhooks/endpoints/company/{company}',
        operationId: 'webhookEndpointsIndex',
        summary: 'Lister les endpoints webhook marchands',
        tags: ['Webhooks'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Endpoints (secret masqué)')]
    )]
    public function webhookEndpointsIndex(): void {}

    #[OA\Post(
        path: '/api/v1/webhooks/endpoints/company/{company}',
        operationId: 'webhookEndpointsStore',
        summary: 'Créer un endpoint webhook',
        description: 'Le secret `whsec_…` est chiffré au repos et renvoyé une seule fois.',
        tags: ['Webhooks'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['url', 'events'],
            properties: [
                new OA\Property(property: 'url', type: 'string', format: 'uri', example: 'https://marchand.example/webhooks/payhub'),
                new OA\Property(property: 'events', type: 'array', items: new OA\Items(type: 'string'), example: ['payment.succeeded', 'payment.failed', 'refund.succeeded']),
                new OA\Property(property: 'environment', type: 'string', enum: ['sandbox', 'production'], example: 'sandbox'),
            ]
        )),
        responses: [
            new OA\Response(response: 201, description: 'Endpoint créé avec son secret'),
            new OA\Response(response: 422, description: 'URL ou événements invalides', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function webhookEndpointsStore(): void {}

    #[OA\Put(
        path: '/api/v1/webhooks/endpoints/company/{company}/{endpoint}',
        operationId: 'webhookEndpointsUpdate',
        summary: 'Mettre à jour un endpoint webhook',
        tags: ['Webhooks'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'endpoint', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Endpoint mis à jour')]
    )]
    public function webhookEndpointsUpdate(): void {}

    #[OA\Delete(
        path: '/api/v1/webhooks/endpoints/company/{company}/{endpoint}',
        operationId: 'webhookEndpointsDestroy',
        summary: 'Supprimer un endpoint webhook',
        tags: ['Webhooks'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'endpoint', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Endpoint supprimé')]
    )]
    public function webhookEndpointsDestroy(): void {}

    #[OA\Post(
        path: '/api/v1/webhooks/endpoints/company/{company}/{endpoint}/activate',
        operationId: 'webhookEndpointsActivate',
        summary: 'Activer un endpoint webhook',
        tags: ['Webhooks'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'endpoint', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Endpoint activé')]
    )]
    public function webhookEndpointsActivate(): void {}

    #[OA\Post(
        path: '/api/v1/webhooks/endpoints/company/{company}/{endpoint}/deactivate',
        operationId: 'webhookEndpointsDeactivate',
        summary: 'Désactiver un endpoint webhook',
        tags: ['Webhooks'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'endpoint', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Endpoint désactivé (aucune nouvelle livraison)')]
    )]
    public function webhookEndpointsDeactivate(): void {}

    #[OA\Get(
        path: '/api/v1/webhooks/deliveries/company/{company}',
        operationId: 'webhookDeliveriesIndex',
        summary: 'Lister les livraisons webhook',
        tags: ['Webhooks'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath'), new OA\Parameter(ref: '#/components/parameters/PerPage')],
        responses: [new OA\Response(response: 200, description: 'Livraisons avec code HTTP, tentatives et prochaine reprise')]
    )]
    public function webhookDeliveriesIndex(): void {}

    #[OA\Post(
        path: '/api/v1/webhooks/deliveries/company/{company}/{delivery}/retry',
        operationId: 'webhookDeliveriesRetry',
        summary: 'Rejouer une livraison webhook',
        tags: ['Webhooks'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'delivery', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Livraison remise en file'),
            new OA\Response(response: 422, description: 'Livraison non rejouable (déjà livrée ou en cours)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function webhookDeliveriesRetry(): void {}

    #[OA\Post(
        path: '/api/v1/webhooks/deliveries/{delivery}/retry',
        operationId: 'webhookDeliveriesRetryById',
        summary: 'Rejouer une livraison par son identifiant public (ULID)',
        tags: ['Webhooks'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'delivery', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'evt_01J9Z8K5X6'))],
        responses: [
            new OA\Response(response: 200, description: 'Livraison remise en file'),
            new OA\Response(response: 404, description: 'Livraison introuvable', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function webhookDeliveriesRetryById(): void {}

    // ─────────────────────────────────────────────────────────────────────
    // Fournisseurs (PSP) & frais
    // ─────────────────────────────────────────────────────────────────────

    #[OA\Get(
        path: '/api/v1/providers',
        operationId: 'providersIndex',
        summary: 'Catalogue des PSP',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'PSP disponibles et configurés pour le tenant')]
    )]
    public function providersIndex(): void {}

    #[OA\Post(
        path: '/api/v1/providers',
        operationId: 'providersStore',
        summary: 'Déclarer un PSP (plateforme)',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 201, description: 'PSP créé'),
            new OA\Response(response: 403, description: 'Réservé aux comptes plateforme', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function providersStore(): void {}

    #[OA\Get(
        path: '/api/v1/providers/{provider}',
        operationId: 'providersShow',
        summary: 'Détail d\'un PSP',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'PSP et ses moyens de paiement')]
    )]
    public function providersShow(): void {}

    #[OA\Put(
        path: '/api/v1/providers/{provider}',
        operationId: 'providersUpdate',
        summary: 'Mettre à jour un PSP',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'PSP mis à jour')]
    )]
    public function providersUpdate(): void {}

    #[OA\Post(
        path: '/api/v1/providers/{provider}/activate',
        operationId: 'providersActivate',
        summary: 'Activer un PSP',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'PSP actif')]
    )]
    public function providersActivate(): void {}

    #[OA\Post(
        path: '/api/v1/providers/{provider}/deactivate',
        operationId: 'providersDeactivate',
        summary: 'Désactiver un PSP (plus aucune nouvelle initiation)',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'PSP désactivé')]
    )]
    public function providersDeactivate(): void {}

    #[OA\Get(
        path: '/api/v1/providers/{provider}/stats',
        operationId: 'providersStats',
        summary: 'Statistiques d\'un PSP',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Volumes, taux de succès et latence')]
    )]
    public function providersStats(): void {}

    #[OA\Delete(
        path: '/api/v1/providers/{provider}',
        operationId: 'providersDestroy',
        summary: 'Supprimer un PSP',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'PSP supprimé')]
    )]
    public function providersDestroy(): void {}

    #[OA\Get(
        path: '/api/v1/providers/available/company/{company}',
        operationId: 'providersAvailable',
        summary: 'PSP disponibles pour une entreprise',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'PSP utilisables (configurés, actifs, compatibles environnement)')]
    )]
    public function providersAvailable(): void {}

    #[OA\Post(
        path: '/api/v1/fees/calculate',
        operationId: 'feesCalculate',
        summary: 'Simuler les frais d\'un paiement',
        description: '`fee = clamp(round_half_up(brut × % / 100) + fixe, min, max)` borné à `<= brut`.',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['amount', 'currency'],
            properties: [
                new OA\Property(property: 'amount', type: 'integer', example: 10000),
                new OA\Property(property: 'currency', type: 'string', example: 'BIF'),
                new OA\Property(property: 'provider_id', type: 'integer', nullable: true),
                new OA\Property(property: 'payment_method', type: 'string', nullable: true, example: 'mobile_money'),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Frais, net et règle appliquée', content: new OA\JsonContent(ref: '#/components/schemas/FeeCalculationResponse')),
            new OA\Response(response: 422, description: 'Montant non entier ou devise inconnue', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function feesCalculate(): void {}

    #[OA\Get(
        path: '/api/v1/fees/company/{company}',
        operationId: 'feesIndex',
        summary: 'Lister les règles de frais',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Règles actives et inactives')]
    )]
    public function feesIndex(): void {}

    #[OA\Post(
        path: '/api/v1/fees/company/{company}',
        operationId: 'feesStore',
        summary: 'Créer une règle de frais',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [
            new OA\Response(response: 201, description: 'Règle créée'),
            new OA\Response(response: 422, description: 'Pourcentage ou bornes invalides', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function feesStore(): void {}

    #[OA\Put(
        path: '/api/v1/fees/company/{company}/{fee}',
        operationId: 'feesUpdate',
        summary: 'Mettre à jour une règle de frais',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'fee', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Règle mise à jour')]
    )]
    public function feesUpdate(): void {}

    #[OA\Delete(
        path: '/api/v1/fees/company/{company}/{fee}',
        operationId: 'feesDestroy',
        summary: 'Supprimer une règle de frais',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'fee', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Règle supprimée')]
    )]
    public function feesDestroy(): void {}

    #[OA\Post(
        path: '/api/v1/fees/company/{company}/{fee}/activate',
        operationId: 'feesActivate',
        summary: 'Activer une règle de frais',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'fee', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Règle active')]
    )]
    public function feesActivate(): void {}

    #[OA\Post(
        path: '/api/v1/fees/company/{company}/{fee}/deactivate',
        operationId: 'feesDeactivate',
        summary: 'Désactiver une règle de frais',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/CompanyPath'),
            new OA\Parameter(name: 'fee', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Règle inactive')]
    )]
    public function feesDeactivate(): void {}

    #[OA\Get(
        path: '/api/v1/fees/default',
        operationId: 'feesDefault',
        summary: 'Règles de frais par défaut de la plateforme',
        tags: ['Fournisseurs & frais'],
        security: [['bearerAuth' => []], ['apiKeyAuth' => [], 'apiSecretAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Barème par défaut par devise')]
    )]
    public function feesDefault(): void {}

    // ─────────────────────────────────────────────────────────────────────
    // Entreprises & équipe
    // ─────────────────────────────────────────────────────────────────────

    #[OA\Get(
        path: '/api/v1/companies',
        operationId: 'companiesIndex',
        summary: 'Lister les entreprises accessibles',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/PerPage')],
        responses: [new OA\Response(response: 200, description: 'Entreprises du périmètre de l\'utilisateur')]
    )]
    public function companiesIndex(): void {}

    #[OA\Post(
        path: '/api/v1/companies',
        operationId: 'companiesStore',
        summary: 'Créer une entreprise',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 201, description: 'Entreprise créée'),
            new OA\Response(response: 422, description: 'Validation échouée', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companiesStore(): void {}

    #[OA\Get(
        path: '/api/v1/companies/{company}',
        operationId: 'companiesShow',
        summary: 'Détail d\'une entreprise',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [
            new OA\Response(response: 200, description: 'Entreprise'),
            new OA\Response(response: 403, description: 'Entreprise hors périmètre', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companiesShow(): void {}

    #[OA\Put(
        path: '/api/v1/companies/{company}',
        operationId: 'companiesUpdate',
        summary: 'Mettre à jour une entreprise',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Entreprise mise à jour')]
    )]
    public function companiesUpdate(): void {}

    #[OA\Post(
        path: '/api/v1/companies/{company}/suspend',
        operationId: 'companiesSuspend',
        summary: 'Suspendre une entreprise',
        description: 'Une entreprise suspendue est refusée par `VerifyApiKeyMiddleware` (`401`/`403`) et par les webhooks sortants.',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Entreprise suspendue')]
    )]
    public function companiesSuspend(): void {}

    #[OA\Post(
        path: '/api/v1/companies/{company}/activate',
        operationId: 'companiesActivate',
        summary: 'Activer une entreprise',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Entreprise active')]
    )]
    public function companiesActivate(): void {}

    #[OA\Post(
        path: '/api/v1/companies/{company}/reactivate',
        operationId: 'companiesReactivate',
        summary: 'Réactiver une entreprise',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Entreprise réactivée')]
    )]
    public function companiesReactivate(): void {}

    #[OA\Get(
        path: '/api/v1/companies/{company}/stats',
        operationId: 'companiesStats',
        summary: 'Statistiques d\'une entreprise',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Volumes, soldes et activité')]
    )]
    public function companiesStats(): void {}

    #[OA\Delete(
        path: '/api/v1/companies/{company}',
        operationId: 'companiesDestroy',
        summary: 'Archiver une entreprise (suppression douce)',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Entreprise archivée')]
    )]
    public function companiesDestroy(): void {}

    #[OA\Post(
        path: '/api/v1/companies/{company}/restore',
        operationId: 'companiesRestore',
        summary: 'Restaurer une entreprise archivée',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Entreprise restaurée')]
    )]
    public function companiesRestore(): void {}

    #[OA\Post(
        path: '/api/v1/companies/{company}/invitations',
        operationId: 'companiesInvite',
        summary: 'Inviter un membre (lien signé)',
        description: 'Les invitations sont signées en HMAC et ne peuvent jamais accorder `merchant_owner` ni `super_admin` à un non-propriétaire.',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['email', 'role'],
            properties: [
                new OA\Property(property: 'email', type: 'string', format: 'email', example: 'comptable@marchand.example'),
                new OA\Property(property: 'role', type: 'string', enum: ['merchant_admin', 'merchant_viewer'], example: 'merchant_viewer'),
            ]
        )),
        responses: [
            new OA\Response(response: 201, description: 'Invitation créée'),
            new OA\Response(response: 403, description: 'Rôle demandé supérieur à ses droits', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function companiesInvite(): void {}

    #[OA\Get(
        path: '/api/v1/companies/{company}/settings',
        operationId: 'companySettingsShow',
        summary: 'Lire les réglages d\'une entreprise',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Réglages (devise, fuseau, notifications)')]
    )]
    public function companySettingsShow(): void {}

    #[OA\Put(
        path: '/api/v1/companies/{company}/settings',
        operationId: 'companySettingsUpdate',
        summary: 'Mettre à jour les réglages',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Réglages mis à jour')]
    )]
    public function companySettingsUpdate(): void {}

    #[OA\Post(
        path: '/api/v1/companies/{company}/settings/notifications',
        operationId: 'companySettingsNotifications',
        summary: 'Configurer les notifications',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/CompanyPath')],
        responses: [new OA\Response(response: 200, description: 'Préférences de notification enregistrées')]
    )]
    public function companySettingsNotifications(): void {}

    #[OA\Get(
        path: '/api/v1/users',
        operationId: 'usersIndex',
        summary: 'Lister les membres du tenant',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(ref: '#/components/parameters/PerPage')],
        responses: [new OA\Response(response: 200, description: 'Page d\'utilisateurs')]
    )]
    public function usersIndex(): void {}

    #[OA\Post(
        path: '/api/v1/users',
        operationId: 'usersStore',
        summary: 'Créer un membre',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 201, description: 'Utilisateur créé'),
            new OA\Response(response: 403, description: 'Élévation de privilège refusée', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function usersStore(): void {}

    #[OA\Get(
        path: '/api/v1/users/{user}',
        operationId: 'usersShow',
        summary: 'Détail d\'un membre',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Utilisateur et rôle effectif')]
    )]
    public function usersShow(): void {}

    #[OA\Put(
        path: '/api/v1/users/{user}',
        operationId: 'usersUpdate',
        summary: 'Mettre à jour un membre',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Utilisateur mis à jour')]
    )]
    public function usersUpdate(): void {}

    #[OA\Delete(
        path: '/api/v1/users/{user}',
        operationId: 'usersDestroy',
        summary: 'Supprimer un membre',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Utilisateur supprimé')]
    )]
    public function usersDestroy(): void {}

    #[OA\Post(
        path: '/api/v1/users/{user}/block',
        operationId: 'usersBlock',
        summary: 'Bloquer un membre',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Utilisateur bloqué')]
    )]
    public function usersBlock(): void {}

    #[OA\Post(
        path: '/api/v1/users/{user}/unblock',
        operationId: 'usersUnblock',
        summary: 'Débloquer un membre',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'user', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Utilisateur débloqué')]
    )]
    public function usersUnblock(): void {}

    #[OA\Get(
        path: '/api/v1/roles-permissions/roles',
        operationId: 'rolesIndex',
        summary: 'Lister les rôles',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Rôles et permissions associées')]
    )]
    public function rolesIndex(): void {}

    #[OA\Post(
        path: '/api/v1/roles-permissions/roles',
        operationId: 'rolesStore',
        summary: 'Créer un rôle',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 201, description: 'Rôle créé'),
            new OA\Response(response: 403, description: 'Rôle réservé à la plateforme', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function rolesStore(): void {}

    #[OA\Get(
        path: '/api/v1/roles-permissions/roles/{id}',
        operationId: 'rolesShow',
        summary: 'Détail d\'un rôle',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Rôle')]
    )]
    public function rolesShow(): void {}

    #[OA\Put(
        path: '/api/v1/roles-permissions/roles/{id}',
        operationId: 'rolesUpdate',
        summary: 'Mettre à jour un rôle',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Rôle mis à jour')]
    )]
    public function rolesUpdate(): void {}

    #[OA\Delete(
        path: '/api/v1/roles-permissions/roles/{id}',
        operationId: 'rolesDestroy',
        summary: 'Supprimer un rôle',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Rôle supprimé')]
    )]
    public function rolesDestroy(): void {}

    #[OA\Post(
        path: '/api/v1/roles-permissions/roles/{id}/sync',
        operationId: 'rolesSync',
        summary: 'Synchroniser les permissions d\'un rôle',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Permissions synchronisées')]
    )]
    public function rolesSync(): void {}

    #[OA\Get(
        path: '/api/v1/roles-permissions/permissions',
        operationId: 'permissionsIndex',
        summary: 'Lister les permissions',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Permissions disponibles')]
    )]
    public function permissionsIndex(): void {}

    #[OA\Post(
        path: '/api/v1/roles-permissions/permissions',
        operationId: 'permissionsStore',
        summary: 'Créer une permission',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 201, description: 'Permission créée')]
    )]
    public function permissionsStore(): void {}

    #[OA\Get(
        path: '/api/v1/roles-permissions/permissions/{id}',
        operationId: 'permissionsShow',
        summary: 'Détail d\'une permission',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Permission')]
    )]
    public function permissionsShow(): void {}

    #[OA\Delete(
        path: '/api/v1/roles-permissions/permissions/{id}',
        operationId: 'permissionsDestroy',
        summary: 'Supprimer une permission',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Permission supprimée')]
    )]
    public function permissionsDestroy(): void {}

    #[OA\Post(
        path: '/api/v1/roles-permissions/assign',
        operationId: 'rolesAssign',
        summary: 'Assigner un rôle à un membre',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Rôle assigné'),
            new OA\Response(response: 403, description: 'Élévation de privilège refusée', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function rolesAssign(): void {}

    #[OA\Post(
        path: '/api/v1/roles-permissions/revoke',
        operationId: 'rolesRevoke',
        summary: 'Révoquer un rôle',
        tags: ['Entreprises'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 200, description: 'Rôle révoqué')]
    )]
    public function rolesRevoke(): void {}
}
