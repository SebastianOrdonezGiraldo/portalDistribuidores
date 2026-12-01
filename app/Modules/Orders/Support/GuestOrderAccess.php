<?php

namespace App\Modules\Orders\Support;

use App\Modules\Orders\Models\Order;

/**
 * Server-side link between a guest order and the session that placed it.
 */
final class GuestOrderAccess
{
    public static function hashFor(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /**
     * Revoke every link of a session that is about to be rotated or destroyed
     * (login, logout). Access that should survive moves with the session payload
     * (orders.guest_access), never with the old id.
     */
    public static function revokeForSession(string $sessionId): void
    {
        Order::query()
            ->whereNull('user_id')
            ->where('guest_session_hash', self::hashFor($sessionId))
            ->update(['guest_session_hash' => null]);
    }
}
