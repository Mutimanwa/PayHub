<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use RuntimeException;

/**
 * Invariant comptable violé : SUM(debit_minor) !== SUM(credit_minor) → rollback complet.
 */
class UnbalancedLedgerException extends RuntimeException {}
