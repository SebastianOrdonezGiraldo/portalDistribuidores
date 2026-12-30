<?php

namespace App\Console\Commands;

use App\Modules\Orders\Models\PaymentUploadToken;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class PrunePaymentUploadTokensCommand extends Command
{
    private const CHUNK = 5000;

    protected $signature = 'payments:prune-upload-links
        {--days=30 : Días que se conserva un enlace después de vencer}
        {--dry-run : Solo cuenta, no borra}';

    protected $description = 'Borra los enlaces para subir comprobantes que vencieron hace tiempo';

    public function handle(): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);

        if ($days === false || $days < 1) {
            $this->error('--days debe ser un número mayor que cero.');

            return self::FAILURE;
        }

        // Kept for a while after expiring: the customer who opens an old link is told
        // that it expired instead of getting a "not found" page.
        $cutoff = now()->subDays($days);
        $old = fn (): Builder => PaymentUploadToken::query()->where('expires_at', '<', $cutoff);

        if ($this->option('dry-run')) {
            $this->info('Enlaces por borrar: '.$old()->count());

            return self::SUCCESS;
        }

        $total = 0;

        do {
            $deleted = $old()->limit(self::CHUNK)->delete();
            $total += $deleted;
        } while ($deleted === self::CHUNK);

        $this->info("Enlaces borrados: {$total}");

        return self::SUCCESS;
    }
}
