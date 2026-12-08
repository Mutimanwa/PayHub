<?php

declare(strict_types=1);

namespace App\Shared\Support;

use InvalidArgumentException;

/**
 * Référentiel ISO 4217 utilisé par le VO Money.
 *
 * Exposants officiels des devises courantes de PayHub et zéro-décimale / trois-décimales ;
 * toute autre devise ISO 4217 alphabétique (USD, EUR, GBP, CDF…) vaut 2 par défaut.
 */
final class Currency
{
    public const DEFAULT_EXPONENT = 2;

    /** @var array<string, int> */
    private const EXPONENTS = [
        // Zéro décimale (ISO 4217)
        'BIF' => 0,
        'CLP' => 0,
        'DJF' => 0,
        'GNF' => 0,
        'ISK' => 0,
        'JPY' => 0,
        'KMF' => 0,
        'KRW' => 0,
        'PYG' => 0,
        'RWF' => 0,
        'UGX' => 0,
        'VND' => 0,
        'VUV' => 0,
        'XAF' => 0,
        'XOF' => 0,
        'XPF' => 0,
        // Trois décimales
        'BHD' => 3,
        'IQD' => 3,
        'JOD' => 3,
        'KWD' => 3,
        'LYD' => 3,
        'OMR' => 3,
        'TND' => 3,
        // Deux décimales explicites
        'USD' => 2,
        'EUR' => 2,
        'GBP' => 2,
        'CHF' => 2,
        'CAD' => 2,
        'CDF' => 2,
        'KES' => 2,
        'TZS' => 2,
        'ZAR' => 2,
        'MGA' => 2,
    ];

    public static function normalize(string $currency): string
    {
        $normalized = strtoupper(trim($currency));

        if (preg_match('/^[A-Z]{3}$/', $normalized) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Code devise ISO 4217 invalide : « %s » (3 lettres attendues).',
                $currency
            ));
        }

        return $normalized;
    }

    public static function isValid(string $currency): bool
    {
        return preg_match('/^[A-Z]{3}$/', strtoupper(trim($currency))) === 1;
    }

    public static function exponent(string $currency): int
    {
        $normalized = self::normalize($currency);

        return self::EXPONENTS[$normalized] ?? self::DEFAULT_EXPONENT;
    }

    /**
     * Nombre d'unités mineures dans une unité majeure (ex. 1 pour BIF, 100 pour USD).
     */
    public static function subunit(string $currency): string
    {
        return bcpow('10', (string) self::exponent($currency), 0);
    }
}
