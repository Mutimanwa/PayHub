<?php

declare(strict_types=1);

namespace App\Shared\Support;

use App\Shared\Exceptions\CurrencyMismatchException;
use App\Shared\Exceptions\MoneyOverflowException;
use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Value Object monétaire immuable.
 *
 * - Stocké exclusivement en entier d'unités mineures (BIF : 1 = 1 BIF ; USD/EUR : 100 = 1,00).
 * - Tous les calculs intermédiaires passent par bcmath (aucun flottant IEEE 754).
 * - Arrondi commercial demi-supérieur (half-up, éloigné de zéro à >= 0,5).
 */
final class Money implements JsonSerializable, Stringable
{
    private const CALC_SCALE = 12;

    private readonly int $minorAmount;

    private readonly string $currency;

    public function __construct(int $minorAmount, string $currency)
    {
        $this->minorAmount = $minorAmount;
        $this->currency = Currency::normalize($currency);
    }

    public static function ofMinor(int $minorAmount, string $currency): self
    {
        return new self($minorAmount, $currency);
    }

    public static function zero(string $currency): self
    {
        return new self(0, $currency);
    }

    /**
     * Produit exact de deux entiers d'unités mineures / quantité avec contrôle de dépassement 64 bits.
     */
    public static function minorProduct(int $minorUnitPrice, int $quantity): int
    {
        return self::toCheckedInt(bcmul((string) $minorUnitPrice, (string) $quantity, 0));
    }

    /**
     * Construit un montant depuis une chaîne décimale en unités MAJEURES (ex. '10.50' USD → 1050).
     * Les flottants sont volontairement refusés pour empêcher toute perte de précision amont.
     */
    public static function fromDecimal(string|int $amount, string $currency): self
    {
        $currency = Currency::normalize($currency);
        $decimal = self::assertDecimalString($amount);
        $exponent = Currency::exponent($currency);

        $scaled = bcmul($decimal, bcpow('10', (string) $exponent, 0), $exponent + self::CALC_SCALE);

        return new self(self::roundToInt($scaled), $currency);
    }

    public function minorAmount(): int
    {
        return $this->minorAmount;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function exponent(): int
    {
        return Currency::exponent($this->currency);
    }

    public function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new CurrencyMismatchException($this->currency, $other->currency);
        }
    }

    public function assertCurrency(string $currency): void
    {
        $normalized = Currency::normalize($currency);

        if ($this->currency !== $normalized) {
            throw new CurrencyMismatchException($this->currency, $normalized);
        }
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);
        $sum = bcadd((string) $this->minorAmount, (string) $other->minorAmount, 0);

        return new self(self::toCheckedInt($sum), $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);
        $diff = bcsub((string) $this->minorAmount, (string) $other->minorAmount, 0);

        return new self(self::toCheckedInt($diff), $this->currency);
    }

    public function negate(): self
    {
        return new self(self::toCheckedInt(bcmul((string) $this->minorAmount, '-1', 0)), $this->currency);
    }

    public function abs(): self
    {
        return $this->isNegative() ? $this->negate() : $this;
    }

    /**
     * Multiplie par un facteur décimal exact (ex. '1.5', '3'), arrondi demi-supérieur à l'unité mineure.
     */
    public function multiply(string|int $factor): self
    {
        $factorString = self::assertDecimalString($factor);
        $product = bcmul((string) $this->minorAmount, $factorString, self::CALC_SCALE);

        return new self(self::roundToInt($product), $this->currency);
    }

    /**
     * Pourcentage du montant (ex. percentage('2.5') sur 10 000 BIF → 250 BIF ;
     * percentage('1') sur 0,50 USD (50 centimes) = 0,005 USD → 1 centime par arrondi demi-supérieur).
     */
    public function percentage(string|int $percent): self
    {
        $percentString = self::assertDecimalString($percent);
        $ratio = bcdiv($percentString, '100', self::CALC_SCALE);

        return $this->multiply($ratio);
    }

    /**
     * Divise par un diviseur décimal non nul (ex. panier moyen), arrondi demi-supérieur.
     */
    public function divide(string|int $divisor): self
    {
        $divisorString = self::assertDecimalString($divisor);

        if (bccomp($divisorString, '0', self::CALC_SCALE) === 0) {
            throw new InvalidArgumentException('Division monétaire par zéro interdite.');
        }

        $quotient = bcdiv((string) $this->minorAmount, $divisorString, self::CALC_SCALE);

        return new self(self::roundToInt($quotient), $this->currency);
    }

    public function min(self $other): self
    {
        $this->assertSameCurrency($other);

        return $this->lessThanOrEqual($other) ? $this : $other;
    }

    public function max(self $other): self
    {
        $this->assertSameCurrency($other);

        return $this->greaterThanOrEqual($other) ? $this : $other;
    }

    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return bccomp((string) $this->minorAmount, (string) $other->minorAmount, 0);
    }

    public function equals(self $other): bool
    {
        return $this->compare($other) === 0;
    }

    public function greaterThan(self $other): bool
    {
        return $this->compare($other) > 0;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->compare($other) >= 0;
    }

    public function lessThan(self $other): bool
    {
        return $this->compare($other) < 0;
    }

    public function lessThanOrEqual(self $other): bool
    {
        return $this->compare($other) <= 0;
    }

    public function isZero(): bool
    {
        return $this->minorAmount === 0;
    }

    public function isPositive(): bool
    {
        return $this->minorAmount > 0;
    }

    public function isNegative(): bool
    {
        return $this->minorAmount < 0;
    }

    /**
     * Représentation décimale exacte en unités majeures (ex. '9750' pour BIF, '97.50' pour USD).
     */
    public function toDecimal(): string
    {
        return bcdiv((string) $this->minorAmount, Currency::subunit($this->currency), $this->exponent());
    }

    /**
     * Format d'affichage déterministe (sans dépendance ext-intl).
     * fr : "9 750 BIF" / "97,50 USD" ; en : "9,750 BIF" / "97.50 USD".
     */
    public function format(string $locale = 'fr'): string
    {
        $exponent = $this->exponent();
        $subunit = (int) Currency::subunit($this->currency);
        $negative = $this->minorAmount < 0;
        $absolute = $negative ? (int) bcmul((string) $this->minorAmount, '-1', 0) : $this->minorAmount;

        $whole = intdiv($absolute, $subunit);
        $remainder = $absolute % $subunit;

        $isFrench = str_starts_with(strtolower($locale), 'fr');
        $groupedWhole = number_format(
            $whole,
            0,
            '.',
            $isFrench ? "\u{202F}" : ','
        );

        $formatted = $groupedWhole;
        if ($exponent > 0) {
            $formatted .= ($isFrench ? ',' : '.').str_pad((string) $remainder, $exponent, '0', STR_PAD_LEFT);
        }

        return ($negative ? '-' : '').$formatted."\u{00A0}".$this->currency;
    }

    public function __toString(): string
    {
        return $this->toDecimal().' '.$this->currency;
    }

    /**
     * @return array{amount: int, currency: string, exponent: int, formatted: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'amount' => $this->minorAmount,
            'currency' => $this->currency,
            'exponent' => $this->exponent(),
            'formatted' => $this->format(),
        ];
    }

    private static function assertDecimalString(string|int $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        $trimmed = trim($value);
        if (preg_match('/^[+-]?(?:\d+|\d+\.\d+|\.\d+)$/', $trimmed) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Valeur décimale invalide pour Money (notation scientifique/flottant interdits) : « %s ».',
                $value
            ));
        }

        return $trimmed;
    }

    /**
     * Arrondi demi-supérieur (half-up away from zero) d'une chaîne décimale bcmath vers un entier vérifié.
     */
    private static function roundToInt(string $decimal): int
    {
        $negative = str_starts_with($decimal, '-');
        $absolute = $negative ? substr($decimal, 1) : $decimal;
        [$whole, $fraction] = array_pad(explode('.', $absolute, 2), 2, '');

        if ($fraction !== '' && $fraction[0] >= '5') {
            $whole = bcadd($whole, '1', 0);
        }

        $signed = ($negative ? '-' : '').$whole;
        if (bccomp($signed, '0', 0) === 0) {
            return 0;
        }

        return self::toCheckedInt($signed);
    }

    public static function checkedIntFromString(string $integer): int
    {
        return self::toCheckedInt($integer);
    }

    private static function toCheckedInt(string $integer): int
    {
        if (bccomp($integer, (string) PHP_INT_MAX, 0) > 0 || bccomp($integer, (string) PHP_INT_MIN, 0) < 0) {
            throw new MoneyOverflowException(sprintf(
                'Dépassement de capacité entier 64 bits pour le montant en unités mineures : %s.',
                $integer
            ));
        }

        return (int) $integer;
    }
}
