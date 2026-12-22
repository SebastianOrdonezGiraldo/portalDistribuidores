<?php

namespace App\Modules\Orders\Support;

use App\Modules\Orders\Models\Order;

/**
 * Customer-facing wording for the receipt upload deadline of a pay order.
 */
final class PaymentDeadline
{
    /**
     * "las 4:17 p. m." today, "las 4:17 p. m. del 23/12/2026" any other day.
     */
    public static function label(Order $order, bool $withDate = false): ?string
    {
        $deadline = $order->payment_reservation_expires_at?->timezone(config('app.timezone'));

        if ($deadline === null) {
            return null;
        }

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
