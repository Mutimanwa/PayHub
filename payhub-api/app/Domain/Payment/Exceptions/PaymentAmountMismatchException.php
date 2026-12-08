<?php

declare(strict_types=1);

namespace App\Domain\Payment\Exceptions;

use RuntimeException;

/**
 * Le montant ou la devise confirmés par le PSP ne correspondent pas au paiement attendu.
 * Erreur définitive (fraude potentielle ou mauvaise configuration) : ne jamais créditer le wallet.
 */
class PaymentAmountMismatchException extends RuntimeException {}
