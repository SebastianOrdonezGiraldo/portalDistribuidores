<?php

namespace App\Console\Commands;

use App\Modules\Orders\Services\QuoteExpiryService;
use Illuminate\Console\Command;

class ExpireQuotesCommand extends Command
{
    protected $signature = 'quotes:expire';

    protected $description = 'Libera las unidades de las cotizaciones vencidas, sin cancelarlas';

    public function handle(QuoteExpiryService $quotes): int
    {
        $result = $quotes->expireOverdue();

        $this->info("Vencidas: {$result['expired']}. Fallidas: {$result['failed']}.");

        return self::SUCCESS;
    }
}
