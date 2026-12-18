<?php

namespace App\Modules\StockAlerts\Enums;

enum StockAlertStatus: string
{
    case Pending = 'pending';
    case Notified = 'notified';
    case Cancelled = 'cancelled';
}
