<?php

declare(strict_types=1);

namespace App\Shared\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Montant en unités mineures entières (convention Stripe).
 *
 * Contrairement à la règle « integer » native de Laravel (basée sur FILTER_VALIDATE_INT,
 * qui accepte 100.0 ou 1.0e2), cette règle rejette tout flottant PHP, toute chaîne avec
 * séparateur décimal (« 10.00 », « 10,00 ») ou notation scientifique (« 1e3 »).
 * Seuls un int ou une chaîne de chiffres (« 10000 ») sont acceptés, bornés par bcmath.
 */
final class MinorAmount implements ValidationRule
{
    public function __construct(
        private readonly int $min = 1,
        private readonly ?int $max = null
    ) {}

    public static function positive(): self
    {
        return new self(min: 1);
    }

    public static function nonNegative(): self
    {
        return new self(min: 0);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_int($value) && ! (is_string($value) && preg_match('/^-?\d+$/', $value) === 1)) {
            $fail(sprintf(
                'Le champ %s doit être un entier en unités mineures (aucun montant décimal/flottant accepté).',
                str_replace('_', ' ', $attribute)
            ));

            return;
        }

        $asString = (string) $value;

        if (bccomp($asString, (string) $this->min, 0) < 0) {
            $fail(sprintf(
                'Le champ %s doit être supérieur ou égal à %d (en unités mineures).',
                str_replace('_', ' ', $attribute),
                $this->min
            ));

            return;
        }

        $upperBound = $this->max ?? PHP_INT_MAX;
        if (bccomp($asString, (string) $upperBound, 0) > 0) {
            $fail(sprintf(
                'Le champ %s ne peut pas dépasser %s (en unités mineures).',
                str_replace('_', ' ', $attribute),
                (string) $upperBound
            ));
        }
    }
}
