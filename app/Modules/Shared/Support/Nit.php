<?php

namespace App\Modules\Shared\Support;

use App\Modules\AuthAccess\Models\Distributor;

/**
 * Colombian tax id. It is stored without the check digit (the "-8" in 900123456-8).
 */
final class Nit
{
    private const WEIGHTS = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];

    /**
     * Digits without the check digit, or null when it is not a NIT or its check digit is wrong.
     * A check digit typed without the dash is only recognised for companies (8 or 9 + 9 digits):
     * a ten digit number starting with 1 is a citizen id.
     */
    public static function normalize(string $value): ?string
    {
        $value = (string) preg_replace('/[\s.]/', '', $value);

        if (preg_match('/^(\d{5,15})-(\d)$/', $value, $parts) === 1) {
            return self::checkDigit($parts[1]) === (int) $parts[2] ? $parts[1] : null;
        }

        if (preg_match('/^\d{5,15}$/', $value) !== 1) {
            return null;
        }

        $base = substr($value, 0, -1);

        return preg_match('/^[89]\d{9}$/', $value) === 1 && self::checkDigit($base) === (int) substr($value, -1)
            ? $base
            : $value;
    }

    /** Also finds companies saved in the past with their check digit. */
    public static function isTaken(string $nit, ?int $exceptDistributorId = null): bool
    {
        $digit = self::checkDigit($nit);

        return Distributor::query()
            ->whereIn('nit', [$nit, $nit.$digit, "{$nit}-{$digit}"])
            ->when($exceptDistributorId, fn ($query, int $id) => $query->whereKeyNot($id))
            ->exists();
    }

    public static function checkDigit(string $nit): int
    {
        $sum = 0;

        foreach (array_reverse(str_split($nit)) as $position => $digit) {
            $sum += (int) $digit * self::WEIGHTS[$position];
        }

        $remainder = $sum % 11;

        return $remainder > 1 ? 11 - $remainder : $remainder;
    }
}
