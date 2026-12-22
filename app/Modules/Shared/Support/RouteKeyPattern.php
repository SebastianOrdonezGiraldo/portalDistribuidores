<?php

namespace App\Modules\Shared\Support;

/**
 * Route regex for implicitly bound models keyed by a PostgreSQL bigint.
 *
 * Without a constraint, /orders/abc reaches PostgreSQL as `where id = 'abc'`
 * (or a value above the bigint range) and fails with a QueryException (500)
 * instead of a 404. The pattern accepts exactly the non-negative integers a
 * bigint can hold, 0..9223372036854775807, with optional leading zeros
 * (PostgreSQL casts '007' to 7, as before this constraint existed).
 */
final class RouteKeyPattern
{
    public const BIGINT_MAX = '9223372036854775807';

    /**
     * Route parameters bound to bigint-keyed models. Keep in sync with the
     * routes: RouteModelBindingConstraintsTest fails when a route binds a
     * bigint-keyed model through a parameter that is missing here.
     */
    public const BIGINT_PARAMETERS = [
        'advisor',
        'branch',
        'catalogBanner',
        'category',
        'distributor',
        'document',
        'identityRequest',
        'order',
        'photo',
        'product',
        'productDocument',
        'user',
        'video',
    ];

    public static function bigint(): string
    {
        return '0*'.self::upTo(self::BIGINT_MAX);
    }

    /**
     * Regex matching the decimal integers 0..$max, without leading zeros.
     */
    public static function upTo(string $max): string
    {
        $length = strlen($max);
        $alternatives = [];

        if ($length > 1) {
            // Every number with fewer digits than $max.
            $alternatives[] = '[0-9]{1,'.($length - 1).'}';
        }

        // Same length as $max: share a prefix with $max, then a smaller digit,
        // then anything.
        for ($i = 0; $i < $length; $i++) {
            $digit = (int) $max[$i];
            $lowest = $i === 0 && $length > 1 ? 1 : 0;

            if ($digit > $lowest) {
                $rest = $length - $i - 1;
                $alternatives[] = substr($max, 0, $i)
                    .'['.$lowest.'-'.($digit - 1).']'
                    .($rest > 0 ? '[0-9]{'.$rest.'}' : '');
            }
        }

        $alternatives[] = $max;

        return '(?:'.implode('|', $alternatives).')';
    }
}
