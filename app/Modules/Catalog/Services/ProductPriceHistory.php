<?php

namespace App\Modules\Catalog\Services;

use App\Models\User;
use App\Modules\Catalog\Enums\PriceChangeSource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPriceChange;
use App\Modules\Catalog\Models\ProductVariant;
use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * Records price changes from the Product and ProductVariant model events.
 */
final class ProductPriceHistory
{
    private static ?PriceChangeSource $source = null;

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function from(PriceChangeSource $source, Closure $callback): mixed
    {
        $previous = self::$source;
        self::$source = $source;

        try {
            return $callback();
        } finally {
            self::$source = $previous;
        }
    }

    public static function record(Product|ProductVariant $item): void
    {
        $isNew = $item->wasRecentlyCreated && ! $item->wasChanged();

        // With options, the product only repeats the lowest price of its options.
        if (($item instanceof Product && $item->variant_attribute_id !== null)
            || (! $isNew && ! $item->wasChanged(['price', 'silver_price']))) {
            return;
        }

        $user = Auth::user();

        ProductPriceChange::query()->create([
            'product_id' => $item instanceof Product ? $item->id : $item->product_id,
            'product_variant_id' => $item instanceof ProductVariant ? $item->id : null,
            'variant_label' => $item instanceof ProductVariant ? $item->attributeValue?->value : null,
            'user_id' => $user instanceof User ? $user->id : null,
            'user_name' => $user instanceof User ? $user->name : null,
            'source' => self::$source ?? match (true) {
                ! $user instanceof User => PriceChangeSource::System,
                $isNew => PriceChangeSource::Created,
                default => PriceChangeSource::Editor,
            },
            'previous_price' => $isNew ? null : $item->getOriginal('price'),
            'new_price' => $item->price ?? 0,
            'previous_silver_price' => $isNew ? null : $item->getOriginal('silver_price'),
            'new_silver_price' => $item->silver_price ?? 0,
        ]);
    }
}
