<?php

declare(strict_types=1);

namespace App\Application\Http\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Racine de la spécification OpenAPI 3.0 de PayHub.
 * Les annotations fines des endpoints du MVP sont complétées progressivement (M2 → M4).
 */
#[OA\Info(
    version: '1.0.0',
    title: 'PayHub API',
    description: <<<'DESC'
Passerelle de paiement unifiée multi-tenant (Mobile Money & PSP internationaux).

## Conventions financières (M2)
- Tous les montants (`amount`, `fee`, `net_amount`, `balance`, `unit_price`…) sont des **entiers stricts en unités mineures** (convention Stripe) :
  - `BIF`, `XOF`, `XAF`, `RWF`, `JPY` (exposant 0) : `10000` = 10 000 BIF ;
  - `EUR`, `USD` (exposant 2) : `10000` = 100,00 EUR/USD.
- Aucun flottant ni chaîne décimale n'est accepté (`100.0`, `"10.00"`, `"1e3"` → `422`).
- Chaque réponse monétaire expose l'entier brut, `currency` (ISO 4217) et `*_formatted` (affichage).

## Idempotence (`POST /payments`)
- Clé transmise via l'en-tête `Idempotency-Key` (ou `idempotency_key`).
- Première requête → `201 Created`.
- Même clé + même charge utile normalisée (SHA-256) → `200 OK` + en-tête `Idempotent-Replay: true` (même ressource, aucun doublon).
- Même clé + charge utile différente → `409 Conflict`.
DESC
)]
#[OA\Server(url: '/api/v1', description: 'PayHub API v1')]
#[OA\SecurityScheme(securityScheme: 'bearerAuth', type: 'http', scheme: 'bearer', bearerFormat: 'Sanctum', description: 'Jeton d\'accès Sanctum (humains / back-office), avec en-tête X-Company-Id si plusieurs entreprises.')]
#[OA\SecurityScheme(securityScheme: 'apiKeyAuth', type: 'apiKey', in: 'header', name: 'X-PUBLIC-KEY', description: 'Clé publique marchand (pk_test_… / pk_live_…). À combiner avec apiSecretAuth.')]
#[OA\SecurityScheme(securityScheme: 'apiSecretAuth', type: 'apiKey', in: 'header', name: 'X-SECRET-KEY', description: 'Clé secrète marchand (sk_test_… / sk_live_…). À combiner avec apiKeyAuth.')]
final class OpenApiSpec {}
