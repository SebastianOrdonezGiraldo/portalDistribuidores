<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\ContaPymeSyncRun;

/**
 * Whether the stock sold in the portal can be trusted. What matters is how long
 * ago the last good synchronization was: one failed run fixes itself in the
 * next one, and a run in progress says nothing.
 */
class ContaPymeSyncHealth
{
    public function __construct(
        private readonly ContaPymeSyncState $state,
    ) {}

    /**
     * @return array{healthy: bool, running: bool, title: string, detail: string, missing: int}
     */
    public function summary(): array
    {
        $enabled = (bool) config('contapyme.enabled');
        $lastSuccess = ContaPymeSyncRun::query()->where('status', 'completed')->latest('finished_at')->first()?->finished_at;
        $stale = $lastSuccess === null || $lastSuccess->lt(now()->subSeconds((int) config('contapyme.stock_stale_after')));
        $healthy = $enabled && ! $stale;

        return [
            'healthy' => $healthy,
            'running' => $this->state->isRunning(),
            'title' => match (true) {
                ! $enabled => 'La sincronización con ContaPyme está apagada',
                $lastSuccess === null => 'ContaPyme nunca se ha sincronizado',
                $stale => 'ContaPyme no se sincroniza desde '.$lastSuccess->diffForHumans(),
                default => 'Existencias al día con ContaPyme',
            },
            'detail' => $healthy
                ? 'Última sincronización '.$lastSuccess->diffForHumans().'.'
                : trim('Las existencias del portal pueden no ser las reales. '.($enabled ? $this->lastFailure() : '')),
            'missing' => Product::query()->active()->where('stock_sync_status', 'missing_contapyme')->count(),
        ];
    }

    private function lastFailure(): string
    {
        $run = ContaPymeSyncRun::query()->whereIn('status', ['completed', 'failed'])->latest('created_at')->first();

        return $run?->status === 'failed' ? (string) $run->summary : '';
    }
}
