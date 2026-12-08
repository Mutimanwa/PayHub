<?php

declare(strict_types=1);

namespace App\Infrastructure\PaymentProviders\Support;

use App\Domain\Provider\Models\CompanyProvider;

/**
 * Masque les secrets PSP avant toute écriture dans `provider_logs` ou dans un message d'exception.
 */
final class SecretRedactor
{
    public const PLACEHOLDER = '***REDACTED***';

    /**
     * Clés sensibles (comparaison normalisée sans séparateurs, en minuscules).
     */
    private const SENSITIVE_KEYS = [
        'authorization',
        'proxyauthorization',
        'apikey',
        'apisecret',
        'clientsecret',
        'clientid',
        'webhooksecret',
        'secret',
        'secretkey',
        'privatekey',
        'password',
        'accesstoken',
        'refreshtoken',
        'bearertoken',
        'xapikey',
        'xsecretkey',
        'subscriptionkey',
        'ocpapsecret',
        'signatures',
        'cardnumber',
        'pan',
        'cvv',
        'cvc',
        'pin',
        'credentials',
    ];

    /**
     * @param  list<string>  $knownSecrets
     */
    public static function text(string $value, array $knownSecrets = []): string
    {
        foreach ($knownSecrets as $secret) {
            if (! is_string($secret) || strlen($secret) < 6) {
                continue;
            }

            $value = str_replace([$secret, rawurlencode($secret)], self::PLACEHOLDER, $value);
        }

        // Jetons usuels (Stripe, Basic/Bearer) éventuellement inconnus du contexte.
        $value = (string) preg_replace('/\b(sk|pk|rk|whsec)_(test|live)_[A-Za-z0-9]{6,}/', '$1_$2_'.self::PLACEHOLDER, $value);
        $value = (string) preg_replace('/(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i', '$1 '.self::PLACEHOLDER, $value);

        return $value;
    }

    /**
     * @param  array<string, string|null>  $headers
     * @param  list<string>  $knownSecrets
     * @return array<string, string|null>
     */
    public static function headers(array $headers, array $knownSecrets = []): array
    {
        $redacted = [];
        foreach ($headers as $name => $value) {
            $normalized = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) $name));
            if (in_array($normalized, self::SENSITIVE_KEYS, true)) {
                $redacted[$name] = $value === null ? null : self::PLACEHOLDER;
            } else {
                $redacted[$name] = is_string($value) ? self::text($value, $knownSecrets) : $value;
            }
        }

        return $redacted;
    }

    /**
     * @param  list<string>  $knownSecrets
     */
    public static function data(mixed $data, array $knownSecrets = [], int $depth = 0): mixed
    {
        if ($depth > 12) {
            return '[depth-limit]';
        }

        if (is_string($data)) {
            return self::text($data, $knownSecrets);
        }

        if (! is_array($data)) {
            return $data;
        }

        $redacted = [];
        foreach ($data as $key => $value) {
            $normalized = is_string($key)
                ? strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $key))
                : '';

            if ($normalized !== '' && (in_array($normalized, self::SENSITIVE_KEYS, true) || str_ends_with($normalized, 'secret') || str_ends_with($normalized, 'apikey'))) {
                // `client_secret` de Stripe PaymentIntent n'est pas une clé marchande, mais on le masque
                // aussi des logs techniques : il ne sert qu'au client final via PaymentResource.
                $redacted[$key] = $value === null ? null : self::PLACEHOLDER;

                continue;
            }

            $redacted[$key] = self::data($value, $knownSecrets, $depth + 1);
        }

        return $redacted;
    }

    /**
     * @return list<string>
     */
    public static function knownSecrets(?CompanyProvider $config): array
    {
        if ($config === null) {
            return [];
        }

        try {
            $credentials = $config->resolvedCredentials();
        } catch (\Throwable) {
            return [];
        }

        $secrets = [];
        array_walk_recursive($credentials, static function (mixed $value) use (&$secrets): void {
            if (is_string($value) && strlen($value) >= 6) {
                $secrets[] = $value;
            }
        });

        return $secrets;
    }

    /**
     * Tronque un corps de réponse pour éviter de saturer `provider_logs` / `merchant_webhook_deliveries`.
     */
    public static function truncate(string $body, int $maxBytes = 8192): string
    {
        if (strlen($body) <= $maxBytes) {
            return $body;
        }

        return substr($body, 0, $maxBytes).'…[tronqué]';
    }
}
