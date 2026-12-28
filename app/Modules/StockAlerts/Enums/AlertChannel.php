<?php

namespace App\Modules\StockAlerts\Enums;

enum AlertChannel: string
{
    case Email = 'email';
    case Whatsapp = 'whatsapp';

    public function statusColumn(): string
    {
        return $this->value.'_status';
    }
}
