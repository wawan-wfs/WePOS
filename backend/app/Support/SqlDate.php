<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Portable SQL fragments for date bucketing (SQLite in dev/CI, MySQL/MariaDB/PostgreSQL in prod).
 * Always returns a raw SQL *expression* — never interpolate user input into `$column`.
 */
class SqlDate
{
    /** 'YYYY-MM-DD' bucket */
    public static function day(string $column): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "strftime('%Y-%m-%d', {$column})",
            'pgsql' => "to_char({$column}, 'YYYY-MM-DD')",
            default => "DATE_FORMAT({$column}, '%Y-%m-%d')",
        };
    }

    /** 'YYYY-MM' bucket */
    public static function month(string $column): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "strftime('%Y-%m', {$column})",
            'pgsql' => "to_char({$column}, 'YYYY-MM')",
            default => "DATE_FORMAT({$column}, '%Y-%m')",
        };
    }

    /** Hour of day 0–23 as an integer expression */
    public static function hour(string $column): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "CAST(strftime('%H', {$column}) AS INTEGER)",
            'pgsql' => "EXTRACT(HOUR FROM {$column})::int",
            default => "HOUR({$column})",
        };
    }

    /** Day of week as an integer expression: 0 = Sunday … 6 = Saturday */
    public static function weekday(string $column): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "CAST(strftime('%w', {$column}) AS INTEGER)",
            'pgsql' => "EXTRACT(DOW FROM {$column})::int",
            default => "(DAYOFWEEK({$column}) - 1)",
        };
    }
}
