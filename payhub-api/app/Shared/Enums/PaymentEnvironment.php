<?php

/**
 * Environnements pour les paiements
 */

namespace App\Shared\Enums;

enum PaymentEnvironment: string
{
    case SANDBOX = 'sandbox';
    case PRODUCTION = 'production';

    public function label(): string
    {
        return match ($this) {
            self::SANDBOX => 'Sandbox (Test)',
            self::PRODUCTION => 'Production (Live)',
        };
    }

    public function isProduction(): bool
    {
        return $this === self::PRODUCTION;
    }

    public function isSandbox(): bool
    {
        return $this === self::SANDBOX;
    }
}
