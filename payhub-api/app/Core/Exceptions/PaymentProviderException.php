<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Échec de communication ou rejet explicite d'un PSP.
 *
 * `$indeterminate === true` signifie que le résultat côté PSP est INCONNU
 * (timeout de lecture, coupure réseau après envoi, 5xx après acceptation possible) :
 * le moteur NE DOIT PAS marquer le paiement ou le remboursement comme échoué,
 * mais le laisser en `processing` jusqu'au webhook ou à `fetchStatus()`.
 */
class PaymentProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $providerSlug,
        public readonly ?int $httpCode = null,
        public readonly bool $indeterminate = false,
        public readonly ?string $providerCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function isIndeterminate(): bool
    {
        return $this->indeterminate;
    }
}
