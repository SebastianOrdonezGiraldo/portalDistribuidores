<?php

namespace App\Console\Commands;

use App\Modules\Inventory\Models\ContaPymeSyncRun;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class PruneContaPymeSyncRunsCommand extends Command
{
    private const CHUNK = 5000;

    protected $signature = 'contapyme:prune-runs
        {--days=30 : Días de historial que se conservan}
        {--dry-run : Solo cuenta, no borra}';

    protected $description = 'Borra el historial viejo de sincronizaciones con ContaPyme';

    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);

        if ($days === false || $days < 1) {
            $this->error('--days debe ser un número mayor que cero.');

            return self::FAILURE;
        }

        // The last good run stays: it is how the portal knows how old its stock is.
        $lastSuccessId = ContaPymeSyncRun::query()->where('status', 'completed')->latest('finished_at')->value('id');
        $cutoff = now()->subDays($days);
        $old = fn (): Builder => ContaPymeSyncRun::query()
            ->where('created_at', '<', $cutoff)
            ->when($lastSuccessId !== null, fn (Builder $query) => $query->whereKeyNot($lastSuccessId));

        if ($this->option('dry-run')) {
            $this->info('Registros por borrar: '.$old()->count());

            return self::SUCCESS;
        }

        $total = 0;

        // Small batches, so a synchronization never waits for a long delete.
        do {
            $deleted = $old()->limit(self::CHUNK)->delete();
            $total += $deleted;
        } while ($deleted === self::CHUNK);

        $this->info("Registros borrados: {$total}");

        return self::SUCCESS;
    }
}
