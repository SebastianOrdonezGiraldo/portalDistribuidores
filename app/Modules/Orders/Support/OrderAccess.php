<?php

namespace App\Modules\Orders\Support;

use App\Modules\Orders\Models\Order;
use Illuminate\Support\Facades\Auth;

/**
 * Who may open an order or act on it from the storefront: an admin, its company,
 * who placed it, or the guest session that created it.
 */
final class OrderAccess
{
    public static function allows(Order $order): bool
    {
        $user = Auth::user();

        if ($user?->isAdmin()) {
            return true;
        }

        if ($user?->isDistributor() && $user->distributor_id === $order->distributor_id) {
            return true;
        }

        if ($user && $order->user_id === $user->id) {
            return true;
        }

        if (GuestOrderAccess::sessionGrants($order)) {
            return true;
        }

        // Guest orders also carry the hash of the session that placed them, so the
        // same browser keeps access if its session payload was lost/overwritten. The
        // link is only honoured within one session lifetime from the order: an
        // expired or abandoned session id cannot recover the order later. Logging
        // in/out revokes it (GuestOrderAccess::revokeForSession), durably: an order
        // committed after the revocation is refused too.
        return $user === null
            && $order->user_id === null
            && is_string($order->guest_session_hash)
            && $order->created_at->greaterThan(now()->subMinutes(GuestOrderAccess::lifetimeMinutes()))
            && hash_equals($order->guest_session_hash, GuestOrderAccess::hashFor(session()->getId()))
            && ! GuestOrderAccess::isRevoked($order->guest_session_hash);
    }
}
