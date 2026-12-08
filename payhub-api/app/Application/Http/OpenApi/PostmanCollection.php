<?php

declare(strict_types=1);

namespace App\Application\Http\OpenApi;

/**
 * Génère le kit Postman (collection + environnements) depuis la spécification OpenAPI.
 *
 * Les fichiers produits sont versionnés dans `docs/postman/` : la CI et
 * `OpenApiContractTest` vérifient qu'ils restent identiques à la sortie du générateur,
 * ce qui garantit qu'aucun endpoint documenté n'est absent du kit d'essai.
 */
final class PostmanCollection
{
    public const SCHEMA = 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json';

    /**
     * @param  array<string, mixed>  $spec  Spécification OpenAPI décodée
     * @return array<string, string> Nom de fichier → contenu JSON (terminé par un saut de ligne)
     */
    public static function build(array $spec): array
    {
        $files = [
            'payhub-api.postman_collection.json' => self::collection($spec, 'http://localhost:8000'),
            'payhub-local.postman_environment.json' => self::environment('PayHub — local', 'http://localhost:8000'),
            'payhub-staging.postman_environment.json' => self::environment('PayHub — staging', 'https://staging-api.payhub.example'),
        ];

        return array_map(
            static fn (array $payload): string => json_encode(
                $payload,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            )."\n",
            $files,
        );
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private static function collection(array $spec, string $baseUrl): array
    {
        /** @var array<string, list<array<string, mixed>>> $folders */
        $folders = [];

        /** @var array<string, array<string, mixed>> $paths */
        $paths = $spec['paths'] ?? [];

        foreach ($paths as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if (! is_array($operation)) {
                    continue;
                }

                $tag = (string) ($operation['tags'][0] ?? 'Divers');
                $folders[$tag][] = self::request($path, (string) $method, $operation);
            }
        }

        $items = [];
        ksort($folders);
        foreach ($folders as $tag => $requests) {
            usort($requests, static fn (array $a, array $b): int => strcmp((string) $a['name'], (string) $b['name']));
            $items[] = ['name' => $tag, 'item' => $requests];
        }

        return [
            'info' => [
                '_postman_id' => 'payhub-api-v1',
                'name' => 'PayHub API (v1)',
                'description' => 'Collection générée depuis la spécification OpenAPI. Variables : base_url, access_token, company_id, public_key, secret_key.',
                'schema' => self::SCHEMA,
            ],
            'auth' => ['type' => 'noauth'],
            'event' => [],
            'variable' => [['key' => 'base_url', 'value' => $baseUrl]],
            'item' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private static function request(string $path, string $method, array $operation): array
    {
        $rawPath = str_replace(['{', '}'], ['{{', '}}'], $path);
        $method = strtoupper($method);

        $headers = [];
        foreach (self::securitySchemes($operation) as $scheme) {
            if ($scheme === 'bearerAuth') {
                $headers[] = ['key' => 'Authorization', 'value' => 'Bearer {{access_token}}'];
                $headers[] = ['key' => 'X-Company-Id', 'value' => '{{company_id}}'];
            }
            if ($scheme === 'apiKeyAuth') {
                $headers[] = ['key' => 'X-PUBLIC-KEY', 'value' => '{{public_key}}'];
                $headers[] = ['key' => 'X-SECRET-KEY', 'value' => '{{secret_key}}'];
            }
        }

        if ($method === 'POST' && str_contains($path, '/payments')) {
            $headers[] = ['key' => 'Idempotency-Key', 'value' => '{{$guid}}'];
        }

        $body = null;
        /** @var array<string, mixed>|null $content */
        $content = $operation['requestBody']['content'] ?? null;
        if (is_array($content) && isset($content['application/json'])) {
            /** @var mixed $example */
            $example = $content['application/json']['example'] ?? null;
            if (! is_array($example)) {
                $example = $path === '/api/v1/payments'
                    ? ['amount' => 10000, 'currency' => 'BIF', 'customer_phone' => '+25779000000']
                    : [];
            }
            $body = [
                'mode' => 'raw',
                'raw' => json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'options' => ['raw' => ['language' => 'json']],
            ];
            $headers[] = ['key' => 'Content-Type', 'value' => 'application/json'];
        }

        $query = [];
        /** @var list<array<string, mixed>> $parameters */
        $parameters = is_array($operation['parameters'] ?? null) ? $operation['parameters'] : [];
        foreach ($parameters as $parameter) {
            if (! is_array($parameter) || ($parameter['in'] ?? null) !== 'query') {
                continue;
            }
            /** @var array<string, mixed> $schema */
            $schema = is_array($parameter['schema'] ?? null) ? $parameter['schema'] : [];
            $query[] = [
                'key' => (string) ($parameter['name'] ?? ''),
                'value' => (string) ($schema['example'] ?? $schema['default'] ?? ''),
                'disabled' => true,
            ];
        }

        $segments = array_values(array_filter(
            explode('/', trim($path, '/')),
            static fn (string $segment): bool => $segment !== '',
        ));

        $description = trim((string) ($operation['description'] ?? $operation['summary'] ?? ''));
        $name = mb_substr((string) ($operation['summary'] ?? $operation['operationId'] ?? $path), 0, 90);

        return [
            'name' => $name.' — '.$method,
            'request' => [
                'method' => $method,
                'header' => $headers,
                'url' => [
                    'raw' => '{{base_url}}'.$rawPath,
                    'host' => ['{{base_url}}'],
                    'path' => array_map(
                        static fn (string $segment): string => str_replace(['{', '}'], ['{{', '}}'], $segment),
                        $segments,
                    ),
                    'query' => $query,
                ],
                'description' => $description,
                ...($body !== null ? ['body' => $body] : []),
            ],
            'response' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $operation
     * @return list<string>
     */
    private static function securitySchemes(array $operation): array
    {
        $schemes = [];
        /** @var list<array<string, mixed>> $security */
        $security = is_array($operation['security'] ?? null) ? $operation['security'] : [];
        foreach ($security as $requirement) {
            foreach (array_keys($requirement) as $scheme) {
                $schemes[] = (string) $scheme;
            }
        }

        return $schemes;
    }

    /**
     * @return array<string, mixed>
     */
    private static function environment(string $name, string $baseUrl): array
    {
        return [
            'name' => $name,
            'values' => [
                ['key' => 'base_url', 'value' => $baseUrl, 'enabled' => true],
                ['key' => 'access_token', 'value' => '', 'enabled' => true],
                ['key' => 'company_id', 'value' => '1', 'enabled' => true],
                ['key' => 'public_key', 'value' => 'pk_test_…', 'enabled' => true],
                ['key' => 'secret_key', 'value' => 'sk_test_…', 'enabled' => true],
            ],
            '_postman_variable_scope' => 'environment',
        ];
    }
}
