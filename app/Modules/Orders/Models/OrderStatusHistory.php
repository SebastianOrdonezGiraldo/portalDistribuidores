<?php

namespace App\Modules\Orders\Models;

use App\Models\User;
use App\Modules\Shared\Enums\OrderStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $to_status
 * @property string|null $from_status
 * @property string|null $note
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 */
class OrderStatusHistory extends Model
{
    public const QUOTE_EXPIRED = 'quote_expired';

    public const QUOTE_REACTIVATED = 'quote_reactivated';

    public const SHIPPING_UPDATED = 'shipping_updated';

    public const ORDER_UPDATED = 'order_updated';

    protected $fillable = [
        'order_id',
        'from_status',
        'to_status',
        'changed_by_user_id',
        'note',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    /**
     * Name of the event for the people reading the history.
     */
    public function title(): string
    {
        return match ($this->metadata['type'] ?? null) {
            self::QUOTE_EXPIRED => 'Cotización vencida',
            self::QUOTE_REACTIVATED => 'Cotización reactivada',
            self::SHIPPING_UPDATED => 'Guía de envío actualizada',
            self::ORDER_UPDATED => 'Pedido editado',
            default => OrderStatus::tryFrom($this->to_status)?->label() ?? strtoupper($this->to_status),
        };
    }

    /**
     * What the status badge of this event shows.
     */
    public function displayStatus(): string
    {
        return ($this->metadata['type'] ?? null) === self::QUOTE_EXPIRED ? 'quote_expired' : $this->to_status;
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
