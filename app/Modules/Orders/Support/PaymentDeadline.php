<?php

namespace App\Modules\Orders\Support;

use App\Modules\Orders\Models\Order;
use Carbon\CarbonInterface;

/**
 * Customer-facing wording for the deadlines of an order: the receipt of a pay
 * order, or the units held by a quote.
 */
final class PaymentDeadline
{
    /**
     * "las 4:17 p. m." today, "las 4:17 p. m. del 23/12/2026" any other day.
     */
    public static function label(Order $order, bool $withDate = false): ?string
    {
        return self::format($order->payment_reservation_expires_at, $withDate);
    }

    public static function quoteLabel(Order $order, bool $withDate = true): ?string
    {
        return self::format($order->quote_expires_at, $withDate);
    }

    private static function format(?CarbonInterface $deadline, bool $withDate): ?string
    {
        if ($deadline === null) {
            return null;
        }

        $deadline = $deadline->copy()->timezone(config('app.timezone'));

        $label = ($deadline->format('g') === '1' ? 'la ' : 'las ').$deadline->format('g:i').($deadline->hour < 12 ? ' a. m.' : ' p. m.');

        return $withDate || ! $deadline->isToday()
            ? $label.' del '.$deadline->format('d/m/Y')
            : $label;
    }

    public static function secondsLeft(Order $order): int
    {
        $deadline = $order->payment_reservation_expires_at;

        return $deadline === null ? 0 : max(0, $deadline->getTimestamp() - now()->getTimestamp());
    }
}
