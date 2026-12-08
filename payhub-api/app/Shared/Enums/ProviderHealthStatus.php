<?php

/**
 * Statuts de santé des fournisseurs
 */

namespace App\Shared\Enums;

enum ProviderHealthStatus: string
{
    case HEALTHY = 'healthy';
    case DEGRADED = 'degraded';
    case UNHEALTHY = 'unhealthy';
    case UNKNOWN = 'unknown';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::HEALTHY => 'Opérationnel',
            self::DEGRADED => 'Dégradé',
            self::UNHEALTHY => 'Indisponible',
            self::UNKNOWN => 'Inconnu',
        };
    }

    /**
     * Vérifie si le fournisseur est disponible
     */
    public function isAvailable(): bool
    {
        return in_array($this, [self::HEALTHY, self::DEGRADED]);
    }
}
