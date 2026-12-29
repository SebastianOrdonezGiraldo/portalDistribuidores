<?php

namespace App\Modules\Catalog\Models;

use App\Models\User;
use App\Modules\Catalog\Enums\PriceChangeSource;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who changed the Oro or Plata price of a product, when, and from what to what.
 *
 * Written by ProductPriceHistory from the model events, so every screen is covered.
 *
 * @property PriceChangeSource $source
 * @property CarbonInterface $created_at
 */
class ProductPriceChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'product_id',
        'product_variant_id',
        'variant_label',
        'user_id',
        'user_name',
        'source',
        'previous_price',
        'new_price',
        'previous_silver_price',
        'new_silver_price',
    ];

    protected function casts(): array
    {
        return [
            'source' => PriceChangeSource::class,
            'previous_price' => 'decimal:2',
            'new_price' => 'decimal:2',
            'previous_silver_price' => 'decimal:2',
            'new_silver_price' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
