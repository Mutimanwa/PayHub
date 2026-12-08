<?php

namespace App\Shared\Support;

use Carbon\Carbon;

final class DateRange
{
    /**
     * Normalise une plage sur une colonne TIMESTAMP/DATETIME.
     * Une date seule (YYYY-MM-DD) couvre toute la journée, de 00:00:00 à 23:59:59.999999.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function timestamps(string $start, string $end): array
    {
        $startDate = Carbon::parse($start);
        $endDate = Carbon::parse($end);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            $startDate->startOfDay();
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            $endDate->endOfDay();
        }

        return [$startDate, $endDate];
    }

    /**
     * Normalise une plage sur une colonne SQL DATE (Y-m-d).
     *
     * @return array{0: string, 1: string}
     */
    public static function dates(string $start, string $end): array
    {
        return [
            Carbon::parse($start)->toDateString(),
            Carbon::parse($end)->toDateString(),
        ];
    }
}
