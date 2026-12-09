<?php

declare(strict_types=1);

namespace App\Shared\Exceptions;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Clé d'idempotence réutilisée avec un payload différent (HTTP 409 Conflict).
 */
class IdempotencyConflictException extends ConflictHttpException
{
    public function __construct(string $message = 'Cette clé d\'idempotence a déjà été utilisée avec une charge utile différente.')
    {
        parent::__construct($message);
    }
}
