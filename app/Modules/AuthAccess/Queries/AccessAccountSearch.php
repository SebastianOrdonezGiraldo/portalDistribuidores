<?php

namespace App\Modules\AuthAccess\Queries;

use App\Models\User;
use App\Modules\Shared\Support\AccentInsensitiveSql;
use App\Modules\Shared\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds access accounts by name, email or company. Every word must appear, each one in any of them.
 */
final class AccessAccountSearch
{
    /** @param  Builder<User>  $query */
    public static function apply(Builder $query, string $term): void
    {
        foreach (TextNormalizer::tokenize($term) as $word) {
            $query->where(function (Builder $query) use ($word): void {
                AccentInsensitiveSql::orContains($query, AccentInsensitiveSql::expression('users.name'), $word);
                AccentInsensitiveSql::orContains($query, AccentInsensitiveSql::expression('users.email'), $word);

                $query->orWhereHas('distributor', function (Builder $query) use ($word): void {
                    // Nested, so the "or" does not escape from the relation.
                    $query->where(fn (Builder $query) => AccentInsensitiveSql::orContains($query, AccentInsensitiveSql::expression('distributors.name'), $word));
                });
            });
        }
    }
}
