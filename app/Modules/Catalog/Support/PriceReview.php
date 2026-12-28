<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Prices somebody should look at: not set yet ($0), or Plata cheaper than Oro.
 */
final class PriceReview
{
    /** Short reason for the admin, or null when both prices are fine. */
    public static function issue(Product|ProductVariant $item): ?string
    {
        $gold = (float) $item->price;
        $silver = (float) $item->silver_price;

        return match (true) {
            $gold <= 0 && $silver <= 0 => 'Sin precio: no se puede pedir',
            $silver <= 0 => 'Falta el precio Plata: no se puede pedir',
            $gold <= 0 => 'Falta el precio Oro: los clientes Oro no lo pueden pedir',
            $silver < $gold => 'Plata está más barato que Oro',
            default => null,
        };
    }

    /**
     * Published products with a price to review. With options, the prices that count are theirs.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public static function apply(Builder $query): Builder
    {
        $wrong = '(coalesce(price, 0) <= 0 or coalesce(silver_price, 0) <= 0 or silver_price < price)';

        return $query->where('is_active', true)->where(fn (Builder $either) => $either
            ->where(fn (Builder $simple) => $simple
                ->whereRaw($wrong)
                ->whereDoesntHave('variants', fn ($variants) => $variants->where('is_active', true)))
            ->orWhereHas('variants', fn ($variants) => $variants->where('is_active', true)->whereRaw($wrong)));
    }
}
