<?php

namespace App\Modules\Shared\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * SQL to compare text without capitals or accents. Pair it with TextNormalizer::normalize().
 */
final class AccentInsensitiveSql
{
    /** @param  string  $column  trusted column name, never user input */
    public static function expression(string $column): string
    {
        $expression = "coalesce({$column}, '')";

        if (DB::getDriverName() === 'pgsql') {
            return "unaccent(lower({$expression}))";
        }

        foreach (['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'] as $search => $replace) {
            $expression = "replace({$expression}, '{$search}', '{$replace}')";
        }

        return "lower({$expression})";
    }

    /**
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  string  $expression  trusted SQL, never user input
     */
    public static function orContains(Builder $query, string $expression, string $value): void
    {
        $query->orWhereRaw("{$expression} like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%']);
    }
}
