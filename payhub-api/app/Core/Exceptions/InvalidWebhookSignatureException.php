<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use RuntimeException;

/**
 * Signature absente, expirée (hors tolérance anti-rejeu) ou invalide sur un webhook PSP.
 */
class InvalidWebhookSignatureException extends RuntimeException {}
