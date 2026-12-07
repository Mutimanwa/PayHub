<?php

/**
 * Expressions SQL portables entre SQLite (tests/local) et MySQL 8 / PostgreSQL (production).
 */

namespace App\Shared\Support;

use Illuminate\Support\Facades\DB;

final class SqlExpression
{
    public static function yearMonth(string $column): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "strftime('%Y-%m', {$column})",
            'pgsql' => "to_char({$column}, 'YYYY-MM')",
            default => "DATE_FORMAT({$column}, '%Y-%m')",
        };
    }

    public static function hour(string $column): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "CAST(strftime('%H', {$column}) AS INTEGER)",
            'pgsql' => "EXTRACT(HOUR FROM {$column})",
            default => "HOUR({$column})",
        };
    }
}
