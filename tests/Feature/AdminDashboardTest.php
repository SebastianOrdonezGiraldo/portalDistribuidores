<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Inventory\Jobs\SyncContaPymeStockJob;
use App\Modules\Inventory\Models\ContaPymeSyncRun;
use App\Modules\Inventory\Services\ContaPymeSyncState;
use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Enums\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_admin_dashboard(): void
    {
        $this->get('/admin')
            ->assertRedirect('/login');
    }

    public function test_distributor_cannot_access_admin_dashboard(): void
    {
        $distributorUser = User::factory()->create();

        $this->actingAs($distributorUser)
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_admin_can_view_dashboard_with_recent_order_data(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::create([
            'name' => 'Distribuidor Test',
            'status' => 'active',
        ]);

        $order = Order::create([
            'distributor_id' => $distributor->id,
            'user_id' => $admin->id,
            'oc_number' => 'CTC-000999',
            'contact_name' => 'Test Contact',
            'contact_email' => 'test@example.com',
            'company_name' => 'Empresa Test',
            'company_nit' => '900123456',
            'company_address' => 'Calle 1 # 2-3',
            'city' => 'Bogota',
            'phone' => '3001234567',
            'notes' => 'Pedido de prueba',
            'status' => OrderStatus::Submitted,
            'total_amount' => 150000,
            'pdf_path' => null,
        ]);

        $response = $this->actingAs($admin)
            ->get('/admin');

        $response->assertOk();
        $response->assertSee('Hola, '.Str::before($admin->name, ' '));
        $response->assertDontSee('Plataforma Global');
        $response->assertSee('Clientes que compraron');
        $response->assertSee('Sin asesor');
        $response->assertSee($order->oc_number);
        $response->assertDontSee('Buscar producto o categoría');
    }

    public function test_guest_is_redirected_from_sync_endpoint(): void
    {
        $this->post('/admin/stock/sync')
            ->assertRedirect('/login');
    }

    public function test_distributor_cannot_access_sync_endpoint(): void
    {
        $distributorUser = User::factory()->create();

        $this->actingAs($distributorUser)
            ->post('/admin/stock/sync')
            ->assertForbidden();
    }

    public function test_admin_can_trigger_sync(): void
    {
        $admin = User::factory()->admin()->create();
        Cache::flush();
        Queue::fake();
        config(['contapyme.enabled' => true]);

        $response = $this->actingAs($admin)
            ->post('/admin/stock/sync?status=active&page=2');

        $response->assertRedirect('/admin/products?status=active&page=2');
        $response->assertSessionHas('success', fn (string $message) => str_contains($message, 'encolada'));
        Queue::assertPushed(SyncContaPymeStockJob::class);
        $this->assertSame('queued', app(ContaPymeSyncState::class)->status()['state']);
    }

    public function test_sync_endpoint_blocks_dispatch_when_contapyme_is_disabled(): void
    {
        $admin = User::factory()->admin()->create();
        Cache::flush();
        Queue::fake();
        config(['contapyme.enabled' => false]);

        $response = $this->actingAs($admin)
            ->post('/admin/stock/sync?status=active');

        $response->assertRedirect('/admin/products?status=active');
        $response->assertSessionHas('error', fn (string $message) => str_contains($message, 'deshabilitada'));
        Queue::assertNothingPushed();
        $this->assertSame('blocked', app(ContaPymeSyncState::class)->status()['state']);
    }

    public function test_sync_mutex_prevents_concurrent_runs(): void
    {
        $admin = User::factory()->admin()->create();
        Cache::flush();
        config(['contapyme.enabled' => true]);
        app(ContaPymeSyncState::class)->queue();

        $response = $this->actingAs($admin)
            ->post('/admin/stock/sync');

        $response->assertRedirect('/admin/products');
        $response->assertSessionHas('error', fn (string $msg) => str_contains($msg, 'Ya hay una sincronización en curso'));
    }

    public function test_sync_endpoint_allows_dispatch_after_a_completed_run(): void
    {
        $admin = User::factory()->admin()->create();
        Cache::flush();
        Queue::fake();
        config(['contapyme.enabled' => true]);

        $state = app(ContaPymeSyncState::class);
        $owner = $state->queue();
        $state->complete('Sincronización completada.');
        $state->release($owner);

        $response = $this->actingAs($admin)
            ->post('/admin/stock/sync');

        $response->assertRedirect('/admin/products');
        $response->assertSessionHas('success', fn (string $message) => str_contains($message, 'encolada'));
        Queue::assertPushed(SyncContaPymeStockJob::class);
    }

    public function test_sync_started_from_the_home_returns_to_the_home(): void
    {
        $admin = User::factory()->admin()->create();
        Cache::flush();
        Queue::fake();
        config(['contapyme.enabled' => true]);

        $this->actingAs($admin)
            ->post('/admin/stock/sync', ['from' => 'home'])
            ->assertRedirect('/admin')
            ->assertSessionHas('success');
    }

    public function test_dashboard_says_when_the_synchronization_is_off(): void
    {
        config(['contapyme.enabled' => false]);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee('La sincronización con ContaPyme está apagada');
    }

    public function test_dashboard_trusts_the_stock_only_after_a_recent_successful_run(): void
    {
        config(['contapyme.enabled' => true, 'contapyme.stock_stale_after' => 900]);
        $admin = User::factory()->admin()->create();
        $this->syncRun('completed', now()->subMinutes(5));
        // The next run in progress, or one isolated failure, is not a problem.
        $this->syncRun('running', null);
        $this->syncRun('failed', now()->subMinute());

        $this->actingAs($admin)->get('/admin')->assertSee('Existencias al día con ContaPyme');

        $this->travel(20)->minutes();

        $this->actingAs($admin)->get('/admin')
            ->assertSee('ContaPyme no se sincroniza desde hace 25 minutos')
            ->assertDontSee('Existencias al día con ContaPyme');
    }

    private function syncRun(string $status, ?Carbon $finishedAt): void
    {
        ContaPymeSyncRun::create([
            'id' => (string) Str::uuid(),
            'origin' => 'scheduled',
            'mode' => 'full',
            'status' => $status,
            'started_at' => $finishedAt ?? now(),
            'finished_at' => $finishedAt,
        ]);
    }

    public function test_dashboard_explains_the_last_contapyme_failure(): void
    {
        config(['contapyme.enabled' => true]);
        $admin = User::factory()->admin()->create();
        $runId = (string) Str::uuid();
        ContaPymeSyncRun::create([
            'id' => $runId,
            'origin' => 'scheduled',
            'mode' => 'full',
            'status' => 'failed',
            'started_at' => now()->subMinutes(2),
            'finished_at' => now()->subMinute(),
            'failed' => 3,
            'summary' => 'ContaPyme no respondió durante la consulta masiva.',
        ]);

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertSee('ContaPyme no respondió durante la consulta masiva.');
        $response->assertSee('ContaPyme nunca se ha sincronizado');
        $response->assertDontSee($runId);
    }
}
