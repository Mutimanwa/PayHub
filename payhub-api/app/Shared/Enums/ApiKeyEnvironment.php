<?php

/**
 * Environnements pour les clés API
 */

namespace App\Shared\Enums;

enum ApiKeyEnvironment: string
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
}
