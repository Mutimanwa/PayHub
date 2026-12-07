<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use InvalidArgumentException;

/**
 * Aucun driver PSP enregistré pour ce slug de fournisseur.
 */
class UnsupportedGatewayException extends InvalidArgumentException {}
