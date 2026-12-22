<?php

namespace App\Modules\Shared\Enums;

/**
 * What the assigned advisor is told about the payment of an order.
 */
enum AdvisorPaymentNotice: string
{
    case ReceiptReceived = 'receipt_received';
    case ReviewReminder = 'review_reminder';
    case OrderExpired = 'order_expired';

    public function asksForReview(): bool
    {
        return $this !== self::OrderExpired;
    }
}
