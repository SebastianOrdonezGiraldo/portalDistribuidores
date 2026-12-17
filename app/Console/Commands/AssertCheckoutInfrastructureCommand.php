<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Validates the effective (loaded) configuration that checkout atomicity relies on.
 *
 * Order creation dispatches its PDF/email chain inside the order transaction and
 * serializes POST /orders and cart mutations per session with Route::block. That
 * is only atomic/safe when the queue writes its jobs table on the same DB
 * connection without after_commit, and the cache store supports atomic locks.
 */
class AssertCheckoutInfrastructureCommand extends Command
{
    protected $signature = 'orders:assert-checkout-infrastructure';

    protected $description = 'Falla si la cola o el cache cargados rompen la atomicidad del checkout';

    public function handle(): int
    {
        $errors = [];

        $queueName = (string) config('queue.default');
        $queue = (array) config("queue.connections.{$queueName}", []);
        $defaultDb = (string) config('database.default');

        if (($queue['driver'] ?? null) !== 'database') {
            $errors[] = "queue.default ({$queueName}) must use the database driver.";
        }

        $queueDb = $queue['connection'] ?? null;

        if ($queueDb !== null && $queueDb !== '' && $queueDb !== $defaultDb) {
            $errors[] = "queue connection {$queueName} must use the default DB connection ({$defaultDb}), not {$queueDb}.";
        }

        if (($queue['after_commit'] ?? false) !== false) {
            $errors[] = "queue connection {$queueName} must keep after_commit=false.";
        }

        $cacheName = (string) config('cache.default');
        $cacheDriver = config("cache.stores.{$cacheName}.driver");

        if (! in_array($cacheDriver, ['database', 'redis'], true)) {
            $errors[] = "cache.default ({$cacheName}) must support shared atomic locks (database or redis).";
        }

        foreach ($errors as $error) {
            $this->error($error);
        }

        if ($errors !== []) {
            return self::FAILURE;
        }

        $this->info('Checkout infrastructure OK.');

        return self::SUCCESS;
    }
}
