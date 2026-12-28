<?php

namespace Tests\Feature;

use App\Modules\Inventory\Models\ContaPymeSyncRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PruneContaPymeSyncRunsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_deletes_only_runs_older_than_the_limit(): void
    {
        $old = $this->runFrom(31, 'completed');
        $oldFailure = $this->runFrom(40, 'failed');
        $recent = $this->runFrom(29, 'completed');

        $this->artisan('contapyme:prune-runs --dry-run')->expectsOutput('Registros por borrar: 2')->assertSuccessful();
        $this->assertDatabaseCount('contapyme_sync_runs', 3);

        $this->artisan('contapyme:prune-runs')->expectsOutput('Registros borrados: 2')->assertSuccessful();
        $this->assertModelMissing($old);
        $this->assertModelMissing($oldFailure);
        $this->assertModelExists($recent);
    }

    public function test_the_last_successful_run_is_kept_whatever_its_age(): void
    {
        $this->runFrom(90, 'completed');
        $lastSuccess = $this->runFrom(60, 'completed');
        $this->runFrom(50, 'failed');

        $this->artisan('contapyme:prune-runs')->assertSuccessful();

        $this->assertSame([$lastSuccess->id], ContaPymeSyncRun::query()->pluck('id')->all());
    }

    public function test_an_invalid_limit_deletes_nothing(): void
    {
        $this->runFrom(90, 'failed');

        foreach (['0', '-5', 'abc'] as $days) {
            $this->artisan('contapyme:prune-runs', ['--days' => $days])->assertFailed();
        }

        $this->assertDatabaseCount('contapyme_sync_runs', 1);
    }

    private function runFrom(int $daysAgo, string $status): ContaPymeSyncRun
    {
        $run = new ContaPymeSyncRun;
        $run->forceFill([
            'id' => (string) Str::uuid(), 'origin' => 'scheduled', 'mode' => 'full', 'status' => $status,
            'finished_at' => now()->subDays($daysAgo), 'created_at' => now()->subDays($daysAgo),
        ])->save();

        return $run;
    }
}
