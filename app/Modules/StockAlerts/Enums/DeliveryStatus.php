<?php

namespace App\Modules\StockAlerts\Enums;

enum DeliveryStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Failed = 'failed';
    /** Not sent on purpose: recipient blocked outside production, or inactive client. */
    case Skipped = 'skipped';
}
