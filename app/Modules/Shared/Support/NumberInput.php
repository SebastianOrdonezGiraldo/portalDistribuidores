<?php

namespace App\Modules\Shared\Support;

/**
 * Reads amounts the way people write them here: "45.000", "$1.250.000" or "45.000,50".
 *
 * A single separator followed by exactly three digits separates thousands, because
 * prices and units never carry three decimals.
 */
final class NumberInput
{
    /** @return float|null null when it is empty or is not a number */
    public static function parse(int|float|string|null $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = (string) preg_replace('/[\s\x{A0}\x{202F}$]+|COP/iu', '', (string) $value);

        if (preg_match('/^-?[1-9]\d{0,2}(?:\.\d{3})+(?:,\d+)?$/', $text) === 1) {
            $text = str_replace(['.', ','], ['', '.'], $text);
        } elseif (preg_match('/^-?[1-9]\d{0,2}(?:,\d{3})+(?:\.\d+)?$/', $text) === 1) {
            $text = str_replace(',', '', $text);
        } else {
            $text = str_replace(',', '.', $text);
        }

        return preg_match('/^-?\d+(?:\.\d+)?$/', $text) === 1 ? (float) $text : null;
    }

    /** Keeps what cannot be read, so validation can reject it. */
    public static function normalize(mixed $value): mixed
    {
        return is_string($value) ? self::parse($value) ?? $value : $value;
    }
}
