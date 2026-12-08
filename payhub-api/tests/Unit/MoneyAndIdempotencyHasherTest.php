<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Shared\Exceptions\CurrencyMismatchException;
use App\Shared\Exceptions\MoneyOverflowException;
use App\Shared\Support\Currency;
use App\Shared\Support\IdempotencyHasher;
use App\Shared\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyAndIdempotencyHasherTest extends TestCase
{
    public function test_currency_exponents_and_normalization(): void
    {
        foreach (['BIF', 'XOF', 'XAF', 'RWF', 'JPY'] as $zeroDecimal) {
            $this->assertSame(0, Currency::exponent($zeroDecimal));
        }

        $this->assertSame(2, Currency::exponent('USD'));
        $this->assertSame(2, Currency::exponent('EUR'));
        $this->assertSame(3, Currency::exponent('KWD'));
        $this->assertSame('BIF', Currency::normalize(' bif '));

        $this->expectException(InvalidArgumentException::class);
        Currency::normalize('EURO');
    }

    public function test_money_bif_has_no_decimals_and_usd_has_two(): void
    {
        $bif = Money::ofMinor(10_000, 'BIF');
        $this->assertSame('10000', $bif->toDecimal());
        $this->assertSame("10\u{202F}000\u{00A0}BIF", $bif->format());
        $this->assertSame('10,000 BIF', str_replace("\u{00A0}", ' ', $bif->format('en')));

        $usd = Money::fromDecimal('97.50', 'USD');
        $this->assertSame(9_750, $usd->minorAmount());
        $this->assertSame('97.50', $usd->toDecimal());
        $this->assertSame("97,50\u{00A0}USD", $usd->format());

        // Conversion de chaîne décimale exacte avec arrondi demi-supérieur à l'exposant de la devise.
        $this->assertSame(10_000, Money::fromDecimal('10000.4', 'BIF')->minorAmount());
        $this->assertSame(10_001, Money::fromDecimal('10000.5', 'BIF')->minorAmount());
    }

    public function test_half_up_rounding_away_from_zero_including_0_005_usd_edge_case(): void
    {
        // 0,005 USD = 0,5 centime → 1 centime (demi-supérieur loin de zéro).
        $this->assertSame(1, Money::fromDecimal('0.005', 'USD')->minorAmount());
        $this->assertSame(0, Money::fromDecimal('0.0049', 'USD')->minorAmount());
        $this->assertSame(2, Money::fromDecimal('0.015', 'USD')->minorAmount());
        $this->assertSame(-1, Money::fromDecimal('-0.005', 'USD')->minorAmount());

        // 1 % de 50 centimes = 0,5 centime → 1 centime.
        $this->assertSame(1, Money::ofMinor(50, 'USD')->percentage('1')->minorAmount());
        // 50 % de 3 centimes = 1,5 centime → 2 centimes ; -1 / 2 = -0,5 → -1.
        $this->assertSame(2, Money::ofMinor(3, 'USD')->percentage('50')->minorAmount());
        $this->assertSame(-1, Money::ofMinor(-1, 'USD')->divide(2)->minorAmount());
        $this->assertSame(1, Money::ofMinor(1, 'BIF')->divide(2)->minorAmount());
        $this->assertSame(0, Money::ofMinor(1, 'BIF')->multiply('0.499')->minorAmount());
    }

    public function test_arithmetic_never_mixes_currencies(): void
    {
        $this->expectException(CurrencyMismatchException::class);
        Money::ofMinor(1_000, 'BIF')->add(Money::ofMinor(1_000, 'USD'));
    }

    public function test_int64_overflow_is_detected_via_bcmath(): void
    {
        $this->expectException(MoneyOverflowException::class);
        Money::ofMinor(PHP_INT_MAX, 'BIF')->add(Money::ofMinor(1, 'BIF'));
    }

    public function test_minor_product_checks_int64_bounds(): void
    {
        $this->assertSame(999, Money::minorProduct(333, 3));

        $this->expectException(MoneyOverflowException::class);
        Money::minorProduct(PHP_INT_MAX, 2);
    }

    public function test_division_by_zero_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::ofMinor(100, 'EUR')->divide(0);
    }

    public function test_idempotency_hash_is_canonical_for_key_order_case_and_integer_strings(): void
    {
        $a = [
            'amount' => 10_000,
            'currency' => 'BIF',
            'customer_email' => 'Client@Example.com',
            'metadata' => ['b' => 2, 'a' => 1],
            'idempotency_key' => 'key-1',
            'company_id' => 7,
        ];

        $b = [
            'company_id' => 99,
            'idempotency_key' => 'different-transport-key',
            'metadata' => ['a' => 1, 'b' => 2],
            'currency' => 'bif',
            'amount' => '010000',
            'customer_email' => 'Client@Example.com',
        ];

        $this->assertSame(IdempotencyHasher::hash($a), IdempotencyHasher::hash($b));
    }

    public function test_idempotency_hash_changes_on_amount_or_nested_metadata_company_id(): void
    {
        $base = ['amount' => 10_000, 'currency' => 'BIF', 'metadata' => ['company_id' => 'order-A']];
        $differentAmount = ['amount' => 10_001, 'currency' => 'BIF', 'metadata' => ['company_id' => 'order-A']];
        $differentNestedCompany = ['amount' => 10_000, 'currency' => 'BIF', 'metadata' => ['company_id' => 'order-B']];
        $differentNestedKey = ['amount' => 10_000, 'currency' => 'BIF', 'metadata' => ['company_id' => 'order-A', 'idempotency_key' => 'business-subkey']];

        $this->assertNotSame(IdempotencyHasher::hash($base), IdempotencyHasher::hash($differentAmount));
        $this->assertNotSame(IdempotencyHasher::hash($base), IdempotencyHasher::hash($differentNestedCompany));
        $this->assertNotSame(IdempotencyHasher::hash($base), IdempotencyHasher::hash($differentNestedKey));
    }

    public function test_idempotency_hash_preserves_list_order_for_items(): void
    {
        $first = ['amount' => 200, 'currency' => 'EUR', 'items' => [['sku' => 'A', 'unit_price' => 100], ['sku' => 'B', 'unit_price' => 100]]];
        $swapped = ['amount' => 200, 'currency' => 'EUR', 'items' => [['sku' => 'B', 'unit_price' => 100], ['sku' => 'A', 'unit_price' => 100]]];

        $this->assertNotSame(IdempotencyHasher::hash($first), IdempotencyHasher::hash($swapped));
    }
}
