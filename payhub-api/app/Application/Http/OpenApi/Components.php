<?php

declare(strict_types=1);

namespace App\Application\Http\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Composants OpenAPI partagés (schémas et paramètres) du MVP PayHub.
 *
 * Ces déclarations sont référencées par `MvpEndpoints` (`#/components/schemas/…`,
 * `#/components/parameters/…`) et vérifiées par `OpenApiContractTest`.
 */
final class Components
{
    public function parameters(): void
    {
        // ── Paramètres de chemin ─────────────────────────────────────────
    }

    #[OA\PathParameter(
        parameter: 'PaymentIdPath',
        name: 'payment',
        description: 'Identifiant technique du paiement',
        required: true,
        schema: new OA\Schema(type: 'integer', example: 42)
    )]
    public function paymentIdPath(): void {}

    #[OA\PathParameter(
        parameter: 'RefundIdPath',
        name: 'refund',
        description: 'Identifiant technique du remboursement',
        required: true,
        schema: new OA\Schema(type: 'integer', example: 7)
    )]
    public function refundIdPath(): void {}

    #[OA\PathParameter(
        parameter: 'CompanyPath',
        name: 'company',
        description: 'Identifiant de l\'entreprise (doit appartenir au périmètre de l\'appelant)',
        required: true,
        schema: new OA\Schema(type: 'integer', example: 1)
    )]
    public function companyPath(): void {}

    #[OA\PathParameter(
        parameter: 'CurrencyPath',
        name: 'currency',
        description: 'Code devise ISO 4217',
        required: true,
        schema: new OA\Schema(type: 'string', minLength: 3, maxLength: 3, example: 'BIF')
    )]
    public function currencyPath(): void {}

    #[OA\PathParameter(
        parameter: 'ApiKeyIdPath',
        name: 'id',
        description: 'Identifiant technique de la clé API',
        required: true,
        schema: new OA\Schema(type: 'integer', example: 12)
    )]
    public function apiKeyIdPath(): void {}

    #[OA\QueryParameter(
        parameter: 'PerPage',
        name: 'per_page',
        description: 'Taille de page (1 à 100)',
        schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 15)
    )]
    public function perPage(): void {}

    // ── Schémas génériques ───────────────────────────────────────────────

    #[OA\Schema(
        schema: 'ErrorResponse',
        description: 'Enveloppe d\'erreur normalisée (`success: false`)',
        required: ['success', 'message'],
        properties: [
            new OA\Property(property: 'success', type: 'boolean', example: false),
            new OA\Property(property: 'message', type: 'string', example: 'Cette action n\'est pas autorisée.'),
            new OA\Property(property: 'errors', type: 'object', nullable: true, example: ['amount' => ['Le montant doit être un entier en unités mineures.']]),
            new OA\Property(property: 'request_id', type: 'string', nullable: true, example: 'req_01J9Z8K5X6ABCD'),
        ],
        type: 'object'
    )]
    public function errorResponse(): void {}

    #[OA\Schema(
        schema: 'RegisterRequest',
        description: 'Inscription publique (aucun `role_id` ni `company_id` accepté)',
        required: ['name', 'email', 'password', 'company_name'],
        properties: [
            new OA\Property(property: 'name', type: 'string', example: 'Alice Ndayishimiye'),
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'alice@marchand.example'),
            new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8),
            new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
            new OA\Property(property: 'company_name', type: 'string', example: 'Boutique Gitega'),
            new OA\Property(property: 'phone', type: 'string', nullable: true, example: '+25779000000'),
        ],
        type: 'object'
    )]
    public function registerRequest(): void {}

    #[OA\Schema(
        schema: 'LoginRequest',
        required: ['email', 'password'],
        properties: [
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'alice@marchand.example'),
            new OA\Property(property: 'password', type: 'string', format: 'password'),
        ],
        type: 'object'
    )]
    public function loginRequest(): void {}

    #[OA\Schema(
        schema: 'RefreshTokenRequest',
        required: ['refresh_token'],
        properties: [
            new OA\Property(property: 'refresh_token', type: 'string', example: 'rt_…'),
        ],
        type: 'object'
    )]
    public function refreshTokenRequest(): void {}

    #[OA\Schema(
        schema: 'AuthResponse',
        properties: [
            new OA\Property(property: 'success', type: 'boolean', example: true),
            new OA\Property(property: 'data', type: 'object', properties: [
                new OA\Property(property: 'access_token', type: 'string', example: '1|payhub…'),
                new OA\Property(property: 'refresh_token', type: 'string', example: 'rt_…'),
                new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
                new OA\Property(property: 'expires_in', type: 'integer', example: 3600),
            ]),
        ],
        type: 'object'
    )]
    public function authResponse(): void {}

    #[OA\Schema(
        schema: 'ApiKeyCreatedResponse',
        description: 'La clé secrète n\'est affichée qu\'une seule fois',
        properties: [
            new OA\Property(property: 'success', type: 'boolean', example: true),
            new OA\Property(property: 'data', type: 'object', properties: [
                new OA\Property(property: 'public_key', type: 'string', example: 'pk_test_…'),
                new OA\Property(property: 'secret_key', type: 'string', example: 'sk_test_…'),
                new OA\Property(property: 'environment', type: 'string', example: 'test'),
                new OA\Property(property: 'scopes', type: 'array', items: new OA\Items(type: 'string')),
            ]),
        ],
        type: 'object'
    )]
    public function apiKeyCreatedResponse(): void {}

    #[OA\Schema(
        schema: 'Payment',
        description: 'Paiement ; tous les montants sont des entiers en unités mineures',
        properties: [
            new OA\Property(property: 'id', type: 'integer', example: 42),
            new OA\Property(property: 'reference', type: 'string', example: 'PAY-2026-000042'),
            new OA\Property(property: 'status', type: 'string', enum: ['created', 'validating', 'pending', 'processing', 'success', 'failed', 'cancelled', 'expired', 'refunded', 'partially_refunded']),
            new OA\Property(property: 'amount', type: 'integer', example: 10000),
            new OA\Property(property: 'currency', type: 'string', example: 'BIF'),
            new OA\Property(property: 'amount_formatted', type: 'string', example: '10 000 BIF'),
            new OA\Property(property: 'fee', type: 'integer', example: 250),
            new OA\Property(property: 'net_amount', type: 'integer', example: 9750),
            new OA\Property(property: 'provider_transaction_id', type: 'string', nullable: true, example: 'fake_txn_01'),
            new OA\Property(property: 'payment_url', type: 'string', nullable: true, format: 'uri'),
            new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        ],
        type: 'object'
    )]
    public function payment(): void {}

    #[OA\Schema(
        schema: 'PaymentResponse',
        properties: [
            new OA\Property(property: 'success', type: 'boolean', example: true),
            new OA\Property(property: 'message', type: 'string', example: 'Paiement créé avec succès.'),
            new OA\Property(property: 'data', ref: '#/components/schemas/Payment'),
        ],
        type: 'object'
    )]
    public function paymentResponse(): void {}

    #[OA\Schema(
        schema: 'PaymentListResponse',
        properties: [
            new OA\Property(property: 'success', type: 'boolean', example: true),
            new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Payment')),
            new OA\Property(property: 'meta', type: 'object', properties: [
                new OA\Property(property: 'current_page', type: 'integer', example: 1),
                new OA\Property(property: 'last_page', type: 'integer', example: 3),
                new OA\Property(property: 'per_page', type: 'integer', example: 15),
                new OA\Property(property: 'total', type: 'integer', example: 42),
            ]),
        ],
        type: 'object'
    )]
    public function paymentListResponse(): void {}

    #[OA\Schema(
        schema: 'Refund',
        properties: [
            new OA\Property(property: 'id', type: 'integer', example: 7),
            new OA\Property(property: 'payment_id', type: 'integer', example: 42),
            new OA\Property(property: 'amount', type: 'integer', example: 5000),
            new OA\Property(property: 'currency', type: 'string', example: 'BIF'),
            new OA\Property(property: 'status', type: 'string', enum: ['pending', 'processing', 'succeeded', 'failed', 'cancelled']),
            new OA\Property(property: 'reason', type: 'string', nullable: true, example: 'Retour client'),
            new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        ],
        type: 'object'
    )]
    public function refund(): void {}

    #[OA\Schema(
        schema: 'RefundResponse',
        properties: [
            new OA\Property(property: 'success', type: 'boolean', example: true),
            new OA\Property(property: 'data', ref: '#/components/schemas/Refund'),
        ],
        type: 'object'
    )]
    public function refundResponse(): void {}

    #[OA\Schema(
        schema: 'FeeCalculationResponse',
        properties: [
            new OA\Property(property: 'success', type: 'boolean', example: true),
            new OA\Property(property: 'data', type: 'object', properties: [
                new OA\Property(property: 'gross_amount', type: 'integer', example: 10000),
                new OA\Property(property: 'fee', type: 'integer', example: 250),
                new OA\Property(property: 'net_amount', type: 'integer', example: 9750),
                new OA\Property(property: 'currency', type: 'string', example: 'BIF'),
                new OA\Property(property: 'rule_id', type: 'integer', nullable: true, example: 3),
            ]),
        ],
        type: 'object'
    )]
    public function feeCalculationResponse(): void {}
}
