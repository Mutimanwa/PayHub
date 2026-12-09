<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use InvalidArgumentException;

/**
 * Levée lors d'un débit ou gel dépassant le solde disponible (rendue en HTTP 422).
 */
class InsufficientFundsException extends InvalidArgumentException
{
    public function __construct(
        public readonly int $availableMinor,
        public readonly int $requestedMinor,
        public readonly string $currency,
        string $message = ''
    ) {
        parent::__construct($message !== '' ? $message : sprintf(
            'Solde disponible insuffisant (%d %s disponibles en unités mineures, %d demandés).',
            $availableMinor,
            $currency,
            $requestedMinor
        ));
    }
}
