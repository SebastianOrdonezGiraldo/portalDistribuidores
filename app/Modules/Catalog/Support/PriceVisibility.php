<?php

namespace App\Modules\Catalog\Support;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Single rule for who may see prices in the catalog.
 *
 * Visitors without a session can browse products but never receive prices
 * (protects the price list from competitors). Any authenticated user can:
 * distributor accounts only log in after an admin approves them.
 */
final class PriceVisibility
{
    public static function canView(?Authenticatable $user): bool
    {
        return $user instanceof User;
    }

    public static function forCurrentUser(): bool
    {
        return self::canView(auth()->user());
    }
}
