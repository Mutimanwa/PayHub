<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Http\OpenApi\PostmanCollection;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Garantit que la documentation OpenAPI publiée reste fidèle aux routes réellement exposées.
 *
 * Trois contrôles :
 * 1. chaque opération documentée correspond à une route enregistrée (aucun fantôme) ;
 * 2. chaque route du périmètre MVP est documentée (aucun oubli) ;
 * 3. les références `#/components/...` sont toutes résolues et les schémas de sécurité présents.
 */
class OpenApiContractTest extends TestCase
{
    /** Périmètre MVP : 75 opérations qui doivent impérativement être documentées. */
    private const MVP_OPERATIONS = [
        'POST /api/v1/auth/register',
        'POST /api/v1/auth/login',
        'POST /api/v1/auth/refresh',
        'POST /api/v1/auth/logout',
        'GET /api/v1/auth/me',
        'POST /api/v1/auth/password/forgot',
        'POST /api/v1/auth/password/reset',
        'POST /api/v1/auth/password/change',
        'POST /api/v1/api-keys',
        'GET /api/v1/api-keys/company/{company}',
        'POST /api/v1/api-keys/{id}/rotate',
        'DELETE /api/v1/api-keys/{id}',
        'POST /api/v1/payments',
        'GET /api/v1/payments',
        'GET /api/v1/payments/stats',
        'GET /api/v1/payments/{payment}',
        'GET /api/v1/payments/{payment}/status',
        'POST /api/v1/payments/{payment}/process',
        'POST /api/v1/payments/{payment}/cancel',
        'GET /api/v1/refunds/payment/{payment}',
        'POST /api/v1/refunds/payment/{payment}',
        'GET /api/v1/refunds/payment/{payment}/{refund}',
        'POST /api/v1/refunds/payment/{payment}/{refund}/process',
        'POST /api/v1/refunds/payment/{payment}/{refund}/cancel',
        'GET /api/v1/refunds/company/{company}',
        'GET /api/v1/refunds/company/{company}/stats',
        'GET /api/v1/refunds/company/{company}/monthly',
        'GET /api/v1/wallet/company/{company}',
        'POST /api/v1/wallet/company/{company}',
        'GET /api/v1/wallet/company/{company}/{currency}',
        'GET /api/v1/wallet/company/{company}/{currency}/transactions',
        'POST /api/v1/wallet/company/{company}/{currency}/freeze',
        'POST /api/v1/wallet/company/{company}/{currency}/unfreeze',
        'GET /api/v1/wallet/company/{company}/stats',
        'GET /api/v1/ledger/company/{company}',
        'GET /api/v1/ledger/company/{company}/balance',
        'POST /api/v1/ledger/company/{company}',
        'POST /api/v1/ledger/company/{company}/{entry}/void',
        'POST /api/v1/webhooks/provider/{provider}',
        'GET /api/v1/webhooks/endpoints/company/{company}',
        'POST /api/v1/webhooks/endpoints/company/{company}',
        'PUT /api/v1/webhooks/endpoints/company/{company}/{endpoint}',
        'DELETE /api/v1/webhooks/endpoints/company/{company}/{endpoint}',
        'POST /api/v1/webhooks/endpoints/company/{company}/{endpoint}/activate',
        'POST /api/v1/webhooks/endpoints/company/{company}/{endpoint}/deactivate',
        'GET /api/v1/webhooks/deliveries/company/{company}',
        'POST /api/v1/webhooks/deliveries/company/{company}/{delivery}/retry',
        'POST /api/v1/webhooks/deliveries/{delivery}/retry',
        'GET /api/v1/providers',
        'POST /api/v1/providers',
        'GET /api/v1/providers/{provider}',
        'PUT /api/v1/providers/{provider}',
        'POST /api/v1/providers/{provider}/activate',
        'POST /api/v1/providers/{provider}/deactivate',
        'GET /api/v1/providers/{provider}/stats',
        'DELETE /api/v1/providers/{provider}',
        'GET /api/v1/providers/available/company/{company}',
        'POST /api/v1/fees/calculate',
        'GET /api/v1/fees/company/{company}',
        'POST /api/v1/fees/company/{company}',
        'PUT /api/v1/fees/company/{company}/{fee}',
        'DELETE /api/v1/fees/company/{company}/{fee}',
        'POST /api/v1/fees/company/{company}/{fee}/activate',
        'POST /api/v1/fees/company/{company}/{fee}/deactivate',
        'GET /api/v1/fees/default',
        'GET /api/v1/companies',
        'POST /api/v1/companies',
        'GET /api/v1/companies/{company}',
        'PUT /api/v1/companies/{company}',
        'DELETE /api/v1/companies/{company}',
        'POST /api/v1/companies/{company}/suspend',
        'POST /api/v1/companies/{company}/activate',
        'POST /api/v1/companies/{company}/reactivate',
        'POST /api/v1/companies/{company}/restore',
        'GET /api/v1/companies/{company}/stats',
        'POST /api/v1/companies/{company}/invitations',
        'GET /api/v1/companies/{company}/settings',
        'PUT /api/v1/companies/{company}/settings',
        'POST /api/v1/companies/{company}/settings/notifications',
        'GET /api/v1/users',
        'POST /api/v1/users',
        'GET /api/v1/users/{user}',
        'PUT /api/v1/users/{user}',
        'DELETE /api/v1/users/{user}',
        'POST /api/v1/users/{user}/block',
        'POST /api/v1/users/{user}/unblock',
        'GET /api/v1/roles-permissions/roles',
        'POST /api/v1/roles-permissions/roles',
        'GET /api/v1/roles-permissions/roles/{id}',
        'PUT /api/v1/roles-permissions/roles/{id}',
        'DELETE /api/v1/roles-permissions/roles/{id}',
        'POST /api/v1/roles-permissions/roles/{id}/sync',
        'GET /api/v1/roles-permissions/permissions',
        'POST /api/v1/roles-permissions/permissions',
        'GET /api/v1/roles-permissions/permissions/{id}',
        'DELETE /api/v1/roles-permissions/permissions/{id}',
        'POST /api/v1/roles-permissions/assign',
        'POST /api/v1/roles-permissions/revoke',
    ];

    private function spec(): array
    {
        $this->artisan('l5-swagger:generate')->assertSuccessful();

        $path = storage_path('api-docs/api-docs.json');
        $this->assertFileExists($path);

        /** @var array<string, mixed> $spec */
        $spec = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return $spec;
    }

    public function test_every_documented_operation_matches_a_registered_route(): void
    {
        $spec = $this->spec();

        $registered = [];
        foreach (Route::getRoutes() as $route) {
            /** @var RoutingRoute $route */
            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }
                $registered[$method.' /'.$route->uri()] = true;
            }
        }

        $ghosts = [];
        foreach ($spec['paths'] as $uri => $operations) {
            foreach (array_keys($operations) as $method) {
                $key = strtoupper((string) $method).' '.$uri;
                if (! isset($registered[$key])) {
                    $ghosts[] = $key;
                }
            }
        }

        $this->assertSame([], $ghosts, 'Toute opération documentée doit correspondre à une route réellement enregistrée.');
    }

    public function test_every_mvp_route_is_documented(): void
    {
        $spec = $this->spec();

        $documented = [];
        foreach ($spec['paths'] as $uri => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[strtoupper((string) $method).' '.$uri] = true;
            }
        }

        $missing = array_values(array_filter(
            self::MVP_OPERATIONS,
            static fn (string $operation): bool => ! isset($documented[$operation]),
        ));

        $this->assertSame([], $missing, 'Chaque endpoint du MVP doit être documenté dans OpenAPI.');
        $this->assertGreaterThanOrEqual(count(self::MVP_OPERATIONS), count($documented), 'La spécification ne peut pas régresser.');
    }

    public function test_components_security_schemes_and_references_are_resolved(): void
    {
        $spec = $this->spec();

        foreach (['bearerAuth', 'apiKeyAuth', 'apiSecretAuth'] as $scheme) {
            $this->assertArrayHasKey($scheme, $spec['components']['securitySchemes'], "Schéma de sécurité {$scheme} manquant.");
        }

        foreach (['ErrorResponse', 'Payment', 'PaymentResponse', 'PaymentListResponse', 'Refund', 'RefundResponse', 'CreatePaymentRequest', 'AuthResponse'] as $schema) {
            $this->assertArrayHasKey($schema, $spec['components']['schemas'], "Schéma {$schema} manquant.");
        }

        foreach (['PaymentIdPath', 'RefundIdPath', 'CompanyPath', 'CurrencyPath', 'ApiKeyIdPath', 'PerPage'] as $parameter) {
            $this->assertArrayHasKey($parameter, $spec['components']['parameters'], "Paramètre {$parameter} manquant.");
        }

        $unresolved = [];
        foreach ($this->references($spec) as $reference) {
            if (! $this->referenceExists($spec, $reference)) {
                $unresolved[] = $reference;
            }
        }

        $this->assertSame([], array_values(array_unique($unresolved)), 'Toutes les références `#/components/...` doivent être résolues.');
        $this->assertSame('3.0.0', $spec['openapi']);
        $this->assertStringContainsString('/api/v1', (string) $spec['servers'][0]['url']);
    }

    public function test_postman_collection_is_generated_from_the_published_spec(): void
    {
        $spec = $this->spec();

        $generated = PostmanCollection::build($spec);
        $this->assertSame(0, count(array_diff([
            'payhub-api.postman_collection.json',
            'payhub-local.postman_environment.json',
            'payhub-staging.postman_environment.json',
        ], array_keys($generated))));

        foreach ($generated as $file => $content) {
            $target = base_path('../docs/postman/'.$file);

            $this->assertFileExists($target, "Le kit Postman {$file} doit être versionné.");
            $this->assertSame(
                $content,
                (string) file_get_contents($target),
                "Le kit Postman {$file} est désynchronisé : exécuter `php scripts/postman-collection.php`.",
            );

            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
            $this->assertNotEmpty($decoded);
        }

        // La collection doit couvrir toutes les opérations documentées.
        /** @var array<string, mixed> $collection */
        $collection = json_decode($generated['payhub-api.postman_collection.json'], true, 512, JSON_THROW_ON_ERROR);

        $requests = 0;
        foreach ($collection['item'] as $folder) {
            $requests += count($folder['item']);
        }

        $operations = 0;
        foreach ($spec['paths'] as $operationsByMethod) {
            $operations += count($operationsByMethod);
        }

        $this->assertSame($operations, $requests, 'Chaque opération OpenAPI doit exister dans la collection Postman.');
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<string>
     */
    private function references(array $node): array
    {
        $found = [];
        foreach ($node as $value) {
            if (is_array($value)) {
                $found = array_merge($found, $this->references($value));
            } elseif (is_string($value) && str_starts_with($value, '#/components/')) {
                $found[] = $value;
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function referenceExists(array $spec, string $reference): bool
    {
        $node = $spec;
        foreach (array_slice(explode('/', $reference), 1) as $segment) {
            if (! is_array($node) || ! array_key_exists($segment, $node)) {
                return false;
            }
            $node = $node[$segment];
        }

        return true;
    }
}
