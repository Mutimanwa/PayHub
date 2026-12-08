<?php

/**
 * Formats de rapport disponibles
 */

namespace App\Shared\Enums;

enum ReportFormat: string
{
    case JSON = 'json';
    case CSV = 'csv';
    case EXCEL = 'excel';
    case PDF = 'pdf';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::JSON => 'JSON',
            self::CSV => 'CSV',
            self::EXCEL => 'Excel',
            self::PDF => 'PDF',
        };
    }

    /**
     * Vérifie si le format nécessite une génération en arrière-plan
     */
    public function requiresBackground(): bool
    {
        return in_array($this, [self::EXCEL, self::PDF]);
    }
}
