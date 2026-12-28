<?php

namespace App\Console\Commands;

use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\QuoteExpiryService;
use Illuminate\Console\Command;

/**
 * Quotes from before the deadline existed. Listing is the default; releasing
 * needs the order numbers, so nobody frees every old quote by accident.
 */
class OldQuotesCommand extends Command
{
    protected $signature = 'quotes:old
        {--release=* : Numero de la cotizacion que debe soltar sus unidades (se puede repetir)}';

    protected $description = 'Lista las cotizaciones anteriores al vencimiento automatico que aun apartan unidades';

    public function handle(QuoteExpiryService $quotes): int
    {
        /** @var list<string> $numbers */
        $numbers = array_values(array_unique($this->option('release')));

        if ($numbers !== []) {
            return $this->release($quotes, $numbers);
        }

        $orders = $quotes->oldQuotes()->withSum('activeInventoryHolds as held_units', 'quantity')->get();

        if ($orders->isEmpty()) {
            $this->info('No hay cotizaciones antiguas con unidades apartadas.');

            return self::SUCCESS;
        }

        $this->table(['Cotizacion', 'Fecha', 'Cliente', 'Unidades', 'Total'], $orders->map(fn (Order $order): array => [
            $order->oc_number,
            $order->created_at->format('d/m/Y'),
            $order->company_name,
            (float) $order->getAttribute('held_units'),
            '$'.number_format((float) $order->total_amount, 0, ',', '.'),
        ])->all());
        $this->line('Para soltar las unidades de una: php artisan quotes:old --release='.$orders->first()->oc_number);

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $numbers
     */
    private function release(QuoteExpiryService $quotes, array $numbers): int
    {
        $failed = false;

        foreach ($numbers as $number) {
            $order = $quotes->oldQuotes()->where('oc_number', $number)->first();

            if ($order !== null && $quotes->expire($order)) {
                $this->info("{$number}: unidades liberadas.");

                continue;
            }

            $failed = true;
            $this->error("{$number}: no es una cotizacion antigua con unidades apartadas.");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
