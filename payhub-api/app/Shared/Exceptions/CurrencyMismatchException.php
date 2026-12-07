<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use InvalidArgumentException;

class CurrencyMismatchException extends InvalidArgumentException
{
    public function __construct(string $expected, string $actual)
    {
        parent::__construct(sprintf(
            'Incompatibilité de devises : opération entre %s et %s interdite sans conversion explicite.',
            $expected,
            $actual
        ));
    }
}
