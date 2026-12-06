<?php

declare(strict_types=1);

namespace App\Shared\Support;

/**
 * Empreinte SHA-256 déterministe du payload métier d'une requête idempotente.
 *
 * - Les objets JSON (tableaux associatifs) sont triés récursivement par clé ;
 * - Les listes JSON (ex. items) conservent leur ordre ;
 * - Les entiers mineurs envoyés comme chaîne ("10000") et entier (10000) donnent la même empreinte ;
 * - Les champs de transport (idempotency_key, company_id injecté, en-têtes) sont exclus.
 */
final class IdempotencyHasher
{
    /** @var list<string> */
    private const INTEGER_MINOR_FIELDS = [
        'amount',
        'amount_minor',
        'unit_price',
        'total_price',
        'fixed_amount',
        'min_amount',
        'max_amount',
    ];

    /** @var list<string> */
    private const UPPERCASE_FIELDS = ['currency'];

    /** @var list<string> */
    private const EXCLUDED_FIELDS = ['idempotency_key', 'company_id'];

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function hash(array $payload): string
    {
        $normalized = self::normalizeArray($payload);
        $json = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return hash('sha256', $json);
    }

    /**
     * @param  array<mixed>  $input
     * @return array<mixed>
     */
    private static function normalizeArray(array $input, int $depth = 0): array
    {
        if (! array_is_list($input)) {
            ksort($input, SORT_STRING);
        }

        $output = [];
        foreach ($input as $key => $value) {
            $stringKey = (string) $key;

            if ($depth === 0 && in_array($stringKey, self::EXCLUDED_FIELDS, true)) {
                continue;
            }

            $output[$key] = self::normalizeValue($stringKey, $value, $depth + 1);
        }

        return $output;
    }

    private static function normalizeValue(string $key, mixed $value, int $depth): mixed
    {
        if (is_array($value)) {
            return self::normalizeArray($value, $depth);
        }

        if ($value === null) {
            return null;
        }

        if (in_array($key, self::INTEGER_MINOR_FIELDS, true) && (is_int($value) || (is_string($value) && preg_match('/^\d+$/', $value) === 1))) {
            // Supprime les zéros non significatifs ("00100" → 100) sans dépasser 64 bits.
            return (int) $value;
        }

        if (in_array($key, self::UPPERCASE_FIELDS, true) && is_string($value)) {
            return strtoupper(trim($value));
        }

        return $value;
    }
}
