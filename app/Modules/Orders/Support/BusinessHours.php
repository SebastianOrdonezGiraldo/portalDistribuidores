<?php

namespace App\Modules\Orders\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Office hours of the team: Monday to Friday. Holidays are not taken into account.
 */
final class BusinessHours
{
    public static function isOpen(CarbonInterface $moment): bool
    {
        $local = self::local($moment);

        return $local->isWeekday() && $local->hour >= self::opens() && $local->hour < self::closes();
    }

    public static function minutesBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        $from = self::local($from);
        $to = self::local($to);
        $seconds = 0;

        for ($day = $from->startOfDay(); $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            if ($day->isWeekend()) {
                continue;
            }

            $start = max($from->getTimestamp(), $day->setTime(self::opens(), 0)->getTimestamp());
            $end = min($to->getTimestamp(), $day->setTime(self::closes(), 0)->getTimestamp());
            $seconds += max(0, $end - $start);
        }

        return intdiv($seconds, 60);
    }

    private static function local(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone((string) config('app.timezone'));
    }

    private static function opens(): int
    {
        return (int) config('commerce.payment.review_opens_at', 8);
    }

    private static function closes(): int
    {
        return (int) config('commerce.payment.review_closes_at', 17);
    }
}
