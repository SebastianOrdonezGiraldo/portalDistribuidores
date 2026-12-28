<?php

namespace App\Modules\StockAlerts\Services;

use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\StockAlerts\Enums\AlertChannel;
use App\Modules\StockAlerts\Enums\DeliveryStatus;
use App\Modules\StockAlerts\Enums\StockAlertStatus;
use App\Modules\StockAlerts\Jobs\SendStockAlertJob;
use App\Modules\StockAlerts\Models\StockAlert;
use Illuminate\Support\Facades\DB;

/**
 * Finds open alerts whose item is back and queues one message per channel.
 *
 * It sweeps instead of listening to stock changes because stock moves through
 * several paths: ContaPyme, manual edits, imports and released order holds.
 */
class StockAlertDispatcher
{
    public function dispatchAvailable(): int
    {
        $available = fn ($query) => $query
            ->where('is_active', true)
            ->whereRaw('stock - COALESCE(reserved_stock, 0) >= 1');

        $dispatched = 0;

        StockAlert::query()
            ->where('status', StockAlertStatus::Pending)
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->whereNull('product_variant_id')->whereHas('product', $available))
                ->orWhereHas('variant', $available))
            ->whereHas('user', fn ($query) => $query
                ->where('is_active', true)
                ->whereHas('distributor', fn ($query) => $query->where('status', DistributorStatus::Active->value)))
            ->chunkById(100, function ($alerts) use (&$dispatched): void {
                foreach ($alerts as $alert) {
                    $dispatched += $this->claimAndQueue($alert) ? 1 : 0;
                }
            });

        return $dispatched;
    }

    /** The queue lives in the same database, so the claim and its jobs commit together. */
    private function claimAndQueue(StockAlert $alert): bool
    {
        return DB::transaction(function () use ($alert): bool {
            $claimed = StockAlert::query()
                ->whereKey($alert->id)
                ->where('status', StockAlertStatus::Pending)
                ->update([
                    'status' => StockAlertStatus::Notified,
                    'notified_at' => now(),
                    'email_status' => $alert->by_email ? DeliveryStatus::Queued : null,
                    'whatsapp_status' => $alert->whatsapp_phone !== null ? DeliveryStatus::Queued : null,
                ]);

            if ($claimed !== 1) {
                return false;
            }

            if ($alert->by_email) {
                SendStockAlertJob::dispatch($alert->id, AlertChannel::Email);
            }

            if ($alert->whatsapp_phone !== null) {
                SendStockAlertJob::dispatch($alert->id, AlertChannel::Whatsapp);
            }

            return true;
        });
    }
}
