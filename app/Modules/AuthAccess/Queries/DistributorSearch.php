<?php

namespace App\Modules\AuthAccess\Queries;

use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Shared\Support\AccentInsensitiveSql;
use App\Modules\Shared\Support\Nit;
use App\Modules\Shared\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds companies by name, NIT, contact, email, phone or city, as people type them.
 */
final class DistributorSearch
{
    private const TEXT_COLUMNS = ['name', 'contact_name', 'contact_email', 'city'];

    /** @param  Builder<Distributor>  $query */
    public static function apply(Builder $query, string $term): void
    {
        $words = TextNormalizer::tokenize($term);
        $numbers = self::numbers($term);

        $query->where(function (Builder $query) use ($words, $numbers): void {
            // Every word must appear, each one in any of the fields.
            $query->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->where(function (Builder $query) use ($word): void {
                        foreach (self::TEXT_COLUMNS as $column) {
                            self::orContains($query, AccentInsensitiveSql::expression("distributors.{$column}"), $word);
                        }

                        $query->orWhereHas('user', function (Builder $query) use ($word): void {
                            $query->where(function (Builder $query) use ($word): void {
                                self::orContains($query, AccentInsensitiveSql::expression('users.email'), $word);
                                self::orContains($query, AccentInsensitiveSql::expression('users.name'), $word);
                            });
                        });
                    });
                }
            });

            foreach ($numbers as $number) {
                self::orContains($query, self::digits('distributors.nit'), $number);
                self::orContains($query, self::digits('distributors.phone'), $number);
            }
        });
    }

    /** @return list<string> */
    private static function numbers(string $term): array
    {
        $digits = (string) preg_replace('/[\s.()+\-]/', '', $term);

        if (preg_match('/^\d{3,20}$/', $digits) !== 1) {
            return [];
        }

        // "900.123.456-8" is stored without its check digit; "+57 300…" may be stored without the 57.
        return array_values(array_unique(array_filter([
            $digits,
            Nit::normalize($term),
            preg_match('/^57\d{10}$/', $digits) === 1 ? substr($digits, 2) : null,
        ])));
    }

    /** @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query */
    private static function orContains(Builder $query, string $expression, string $value): void
    {
        $query->orWhereRaw("{$expression} like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%']);
    }

    private static function digits(string $column): string
    {
        $expression = "coalesce({$column}, '')";

        foreach ([' ', '-', '.', '(', ')', '+'] as $character) {
            $expression = "replace({$expression}, '{$character}', '')";
        }

        return $expression;
    }
}
