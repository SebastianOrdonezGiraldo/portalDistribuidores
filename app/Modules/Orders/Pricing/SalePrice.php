<?php

namespace App\Modules\Orders\Pricing;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Shared\Enums\DistributorTier;

/**
 * Whether a product (or variant) can be sold: a price of $0 means nobody has set it yet.
 *
 * Plata is what everybody but Oro pays, and Oro clients also pay it below the Oro
 * minimum. So Plata is always required, and Oro only for Oro clients.
 */
final class SalePrice
{
    public const string MISSING_MESSAGE = 'Este producto todavía no tiene precio publicado. Consúltalo con tu asesor.';

    public static function isSet(Product|ProductVariant $item, ?DistributorTier $tier): bool
    {
        return (float) $item->silver_price > 0
            && ($tier !== DistributorTier::Gold || (float) $item->price > 0);
    }
}
