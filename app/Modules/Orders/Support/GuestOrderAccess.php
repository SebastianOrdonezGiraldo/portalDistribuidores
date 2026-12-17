<?php

namespace App\Modules\Orders\Support;

use App\Modules\Orders\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Server-side link between a guest order and the session that placed it.
 */
final class GuestOrderAccess
{
    public const REVOKED_TABLE = 'revoked_guest_sessions';

    /** Session payload key listing the guest orders this browser placed. */
    public const SESSION_KEY = 'orders.guest_access';

    /**
     * Whether the current session's own guest list grants access to the order.
     *
     * A revoked session id never grants anything: a late request (a checkout that
     * finished after login destroyed that id) can write the list back under the
     * old id. Access that legitimately moved to the new id on login is unaffected,
     * because only the old id is revoked.
     */
    public static function sessionGrants(Order $order): bool
    {
        $guestOrderIds = collect(session(self::SESSION_KEY, []))
            ->map(fn ($id): int => (int) $id)
            ->all();

        return in_array((int) $order->id, $guestOrderIds, true)
            && ! self::isRevoked(self::hashFor(session()->getId()));
    }

    public static function hashFor(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /**
     * Revoke every link of a session that is about to be rotated or destroyed
     * (login, logout). Access that should survive moves with the session payload
     * (orders.guest_access), never with the old id.
     *
     * The revocation is recorded durably and checked when a link is used
     * (isRevoked), so it also covers an order of that session that commits
     * after this runs: it does not depend on the session lock still being held.
     */
    public static function revokeForSession(string $sessionId): void
    {
        $hash = self::hashFor($sessionId);

        DB::table(self::REVOKED_TABLE)->upsert(
            [['session_hash' => $hash, 'revoked_at' => now()]],
            ['session_hash'],
            ['revoked_at'],
        );

        Order::query()
            ->whereNull('user_id')
            ->where('guest_session_hash', $hash)
            ->update(['guest_session_hash' => null]);

        // A link is honoured for one session lifetime from its order; keep each
        // revocation well beyond that (one extra day for slow checkouts).
        DB::table(self::REVOKED_TABLE)
            ->where('revoked_at', '<', now()->subMinutes(self::lifetimeMinutes() + 1440))
            ->delete();
    }

    public static function isRevoked(string $sessionHash): bool
    {
        return DB::table(self::REVOKED_TABLE)->where('session_hash', $sessionHash)->exists();
    }

    public static function lifetimeMinutes(): int
    {
        return (int) config('session.lifetime', 120);
    }
}
