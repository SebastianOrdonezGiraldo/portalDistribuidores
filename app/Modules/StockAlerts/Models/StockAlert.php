<?php

namespace App\Modules\StockAlerts\Models;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\StockAlerts\Enums\DeliveryStatus;
use App\Modules\StockAlerts\Enums\StockAlertStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A client's request to be told, once, when an item is back in stock.
 *
 * @property int $id
 * @property int $user_id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property StockAlertStatus $status
 * @property bool $by_email
 * @property string|null $whatsapp_phone
 * @property Carbon|null $whatsapp_consented_at
 * @property Carbon|null $notified_at
 * @property DeliveryStatus|null $email_status
 * @property DeliveryStatus|null $whatsapp_status
 * @property string|null $whatsapp_message_id
 * @property string|null $whatsapp_error
 * @property-read User|null $user
 * @property-read Product|null $product
 * @property-read ProductVariant|null $variant
 */
class StockAlert extends Model
{
    protected $fillable = [
        'user_id',
        'product_id',
        'product_variant_id',
        'status',
        'by_email',
        'whatsapp_phone',
        'whatsapp_consented_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => StockAlertStatus::class,
            'by_email' => 'boolean',
            'whatsapp_consented_at' => 'datetime',
            'notified_at' => 'datetime',
            'email_status' => DeliveryStatus::class,
            'whatsapp_status' => DeliveryStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** At least one whole unit can be bought right now. */
    public function itemIsAvailable(): bool
    {
        if (! $this->product?->is_active) {
            return false;
        }

        if ($this->product_variant_id === null) {
            return (float) $this->product->available_stock >= 1;
        }

        return $this->variant !== null
            && $this->variant->is_active
            && (float) $this->variant->available_stock >= 1;
    }

    public function itemName(): string
    {
        $value = $this->variant?->attributeValue?->value;

        return $this->product?->name.($value !== null ? ' - '.$value : '');
    }
}
