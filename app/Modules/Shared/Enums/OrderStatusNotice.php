<?php

namespace App\Modules\Shared\Enums;

/** Changes of an order made by the team that the customer is told about by email. */
enum OrderStatusNotice: string
{
    case Dispatched = 'dispatched';
    case ShippingUpdated = 'shipping_updated';
    case Cancelled = 'cancelled';

    public static function forStatus(OrderStatus $status): ?self
    {
        return match ($status) {
            OrderStatus::Dispatched => self::Dispatched,
            OrderStatus::Cancelled => self::Cancelled,
            default => null,
        };
    }
}
