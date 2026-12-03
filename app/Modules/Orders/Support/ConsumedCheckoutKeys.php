<?php

namespace App\Modules\Orders\Support;

use Illuminate\Support\Facades\DB;

/**
 * Durable record that a checkout key (one cart instance) was turned into an
 * order. It outlives the order: deleting an order releases its HOLDs and its
 * orders.idempotency_key, but a stale copy of that cart must still never be
 * ordered again (order_id becomes NULL on delete).
 */
final class ConsumedCheckoutKeys
{
    public const TABLE = 'order_checkout_keys';

    public static function record(string $key, int $orderId): void
    {
        DB::table(self::TABLE)->insert([
            'checkout_key' => $key,
            'order_id' => $orderId,
            'created_at' => now(),
        ]);
    }

    public static function isConsumed(?string $key): bool
    {
        if ($key === null || $key === '') {
            return false;
        }

        return DB::table(self::TABLE)->where('checkout_key', $key)->exists();
    }
}
