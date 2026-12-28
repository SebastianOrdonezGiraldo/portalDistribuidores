<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Mail\DistributorAccountActivatedMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Shared\Enums\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminDistributorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_admin_distributors_index(): void
    {
        $this->get('/admin/distributors')
            ->assertRedirect('/login');
    }

    public function test_distributor_cannot_access_admin_distributors_index(): void
    {
        $distributorUser = User::factory()->create();

        $this->actingAs($distributorUser)
            ->get('/admin/distributors')
            ->assertForbidden();
    }

    public function test_admin_can_filter_and_sort_distributors(): void
    {
        $admin = User::factory()->admin()->create();
        $token = 'ZZ-DIST-FILTER';

        $target = Distributor::create([
            'name' => 'Distribuidor '.$token.' Principal',
            'status' => 'active',
        ]);

        Distributor::create([
            'name' => 'Distribuidor '.$token.' Inactivo',
            'status' => 'suspended',
        ]);

        Distributor::create([
            'name' => 'Distribuidor sin token',
            'status' => 'active',
        ]);

        User::factory()->create([
            'distributor_id' => $target->id,
        ]);

        $this->createOrder($admin, $target, 'CTC-DIST-001');

        $response = $this->actingAs($admin)
            ->get('/admin/distributors?status=active&relation=with_users&q='.$token.'&sort=users_desc&per_page=30');

        $response->assertOk();
        $response->assertSee('Distribuidor '.$token.' Principal');
        $response->assertDontSee('Distribuidor '.$token.' Inactivo');
        $response->assertDontSee('Distribuidor sin token');

        $response->assertViewHas('distributors', function ($distributors) use ($target) {
            if ((int) $distributors->total() !== 1) {
                return false;
            }

            return $distributors->getCollection()->first()?->id === $target->id;
        });

        $response->assertViewHas('metrics', fn (array $metrics) => (int) $metrics['total_distributors'] === 1);
    }

    public function test_admin_distributors_index_includes_recent_orders_summary_for_each_distributor(): void
    {
        $admin = User::factory()->admin()->create();
        $target = Distributor::create([
            'name' => 'Distribuidor detalle pedidos',
            'status' => 'active',
            'city' => 'Bogota',
            'contact_email' => 'detalle@example.com',
            'contact_name' => 'Equipo detalle',
        ]);

        $other = Distributor::create([
            'name' => 'Distribuidor externo',
            'status' => 'active',
        ]);

        $latestOrder = $this->createOrder($admin, $target, 'CTC-RECENT-005', OrderStatus::Sending, 350000);
        $latestOrder->update(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);
        $olderOrder = $this->createOrder($admin, $target, 'CTC-RECENT-004', OrderStatus::Submitted, 120000);
        $olderOrder->update(['created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
        $this->createOrder($admin, $other, 'CTC-OTHER-001', OrderStatus::Rejected, 99999);

        OrderItem::create([
            'order_id' => $latestOrder->id,
            'product_name_snapshot' => 'Producto Alfa',
            'sku_snapshot' => 'SKU-ALFA',
            'qty' => 2,
            'unit_label' => 'und',
            'price_each' => 100000,
            'subtotal' => 200000,
        ]);

        $response = $this->actingAs($admin)->get('/admin/distributors?q=detalle');

        $response->assertOk();
        $response->assertSee('CTC-RECENT-005');
        $response->assertSee('CTC-RECENT-004');
        $response->assertDontSee('CTC-OTHER-001');
        $response->assertSee('Contexto comercial');
        $response->assertSee('Actividad reciente');
        $response->assertSee('Último pedido');
        $response->assertSee('Monto acumulado');

        $response->assertViewHas('distributors', function ($distributors) use ($target, $latestOrder) {
            $distributor = $distributors->getCollection()->firstWhere('id', $target->id);

            if (! $distributor) {
                return false;
            }

            return (float) $distributor->orders_total_amount === 470000.0
                && (int) $distributor->order_status_summary[OrderStatus::Sending->value] === 1
                && (int) $distributor->order_status_summary[OrderStatus::Submitted->value] === 1
                && $distributor->recent_orders->pluck('id')->contains($latestOrder->id);
        });
    }

    public function test_admin_distributors_index_shows_empty_state_for_distributor_without_orders(): void
    {
        $admin = User::factory()->admin()->create();
        Distributor::create([
            'name' => 'Distribuidor sin pedidos panel',
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin)->get('/admin/distributors?q=sin pedidos panel');

        $response->assertOk();
        $response->assertSee('Sin pedidos recientes');
        $response->assertSee('Esta empresa todavía no registra pedidos en el portal.');
    }

    public function test_admin_cannot_delete_distributor_with_users(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::create([
            'name' => 'Distribuidor con usuarios',
            'status' => 'active',
        ]);

        User::factory()->create([
            'distributor_id' => $distributor->id,
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->delete('/admin/distributors/'.$distributor->id, ['_token' => 'test-token'])
            ->assertRedirect();

        $this->assertDatabaseHas('distributors', ['id' => $distributor->id]);
    }

    public function test_admin_cannot_delete_distributor_with_orders(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::create([
            'name' => 'Distribuidor con pedidos',
            'status' => 'active',
        ]);

        $this->createOrder($admin, $distributor, 'CTC-DIST-DELETE-001');

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->delete('/admin/distributors/'.$distributor->id, ['_token' => 'test-token'])
            ->assertRedirect();

        $this->assertDatabaseHas('distributors', ['id' => $distributor->id]);
    }

    public function test_admin_can_toggle_distributor_status(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::create([
            'name' => 'Distribuidor estado',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->patch('/admin/distributors/'.$distributor->id.'/status', [
                '_token' => 'test-token',
                'status' => 'suspended',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('distributors', [
            'id' => $distributor->id,
            'status' => 'suspended',
        ]);
    }

    public function test_admin_sends_activation_email_when_distributor_becomes_active(): void
    {
        Mail::fake();

        $admin = User::factory()->admin()->create();
        $distributor = Distributor::create([
            'name' => 'Distribuidor pendiente',
            'status' => 'pending_review',
            'commercial_advisor_id' => CommercialAdvisor::factory()->create()->id,
        ]);

        $recipient = User::factory()->create([
            'distributor_id' => $distributor->id,
            'is_active' => true,
            'email' => 'cliente.activacion@example.com',
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->patch('/admin/distributors/'.$distributor->id.'/status', [
                '_token' => 'test-token',
                'status' => 'active',
            ])
            ->assertRedirect();

        Mail::assertSent(DistributorAccountActivatedMail::class, function (DistributorAccountActivatedMail $mail) use ($recipient): bool {
            return $mail->hasTo($recipient->email)
                && $mail->user->is($recipient)
                && $mail->distributor->is($recipient->distributor);
        });
    }

    public function test_admin_can_choose_redirect_after_save_on_store_and_update(): void
    {
        $admin = User::factory()->admin()->create();
        $advisor = CommercialAdvisor::factory()->create();

        $stayResponse = $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->post('/admin/distributors', [
                '_token' => 'test-token',
                'name' => 'Distribuidor redirect stay',
                'status' => 'active',
                'commercial_advisor_id' => $advisor->id,
                'after_save' => 'stay',
            ]);

        $created = Distributor::query()->where('name', 'Distribuidor redirect stay')->firstOrFail();
        $stayResponse->assertRedirect('/admin/distributors/'.$created->id.'/edit');

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->post('/admin/distributors', [
                '_token' => 'test-token',
                'name' => 'Distribuidor redirect new',
                'status' => 'active',
                'commercial_advisor_id' => $advisor->id,
                'after_save' => 'new',
            ])
            ->assertRedirect('/admin/distributors/create');

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->put('/admin/distributors/'.$created->id, [
                '_token' => 'test-token',
                'name' => 'Distribuidor redirect index',
                'status' => 'active',
                'commercial_advisor_id' => $advisor->id,
                'after_save' => 'index',
            ])
            ->assertRedirect('/admin/distributors');
    }

    public function test_admin_distributors_index_shows_companies_title(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('/admin/distributors')
            ->assertOk()
            ->assertSee('Empresas distribuidoras')
            ->assertSee('Nueva empresa distribuidora');
    }

    public function test_admin_distributor_edit_shows_linked_account_card_when_user_exists(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::create([
            'name' => 'Empresa Con Cuenta',
            'status' => 'active',
        ]);

        $account = User::factory()->create([
            'name' => 'Cuenta Vinculada',
            'email' => 'cuenta.vinculada@example.com',
            'distributor_id' => $distributor->id,
        ]);

        $this->actingAs($admin)
            ->get('/admin/distributors/'.$distributor->id.'/edit')
            ->assertOk()
            ->assertSee('Cuenta de acceso vinculada')
            ->assertSee('Cuenta Vinculada')
            ->assertSee('cuenta.vinculada@example.com')
            ->assertSee(route('admin.users.edit', $account), false);
    }

    public function test_admin_distributor_edit_shows_create_account_link_when_no_user(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::create([
            'name' => 'Empresa Sin Cuenta',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get('/admin/distributors/'.$distributor->id.'/edit')
            ->assertOk()
            ->assertSee('Esta empresa todavía no tiene una cuenta de acceso vinculada.')
            ->assertSee('Crear cuenta de acceso')
            ->assertSee('admin/users/create?role=distributor', false)
            ->assertSee('distributor_id='.$distributor->id, false);
    }

    public function test_admin_distributors_index_shows_compact_linked_account(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::create([
            'name' => 'Empresa Index Cuenta',
            'status' => 'active',
        ]);

        $account = User::factory()->create([
            'name' => 'Usuario Index',
            'email' => 'usuario.index@example.com',
            'distributor_id' => $distributor->id,
        ]);

        $this->actingAs($admin)
            ->get('/admin/distributors?q=Empresa+Index+Cuenta')
            ->assertOk()
            ->assertSee('Usuario Index')
            ->assertSee('usuario.index@example.com')
            ->assertSee(route('admin.users.edit', $account), false);
    }

    private function createOrder(
        User $admin,
        Distributor $distributor,
        string $ocNumber,
        OrderStatus $status = OrderStatus::Submitted,
        float|int $totalAmount = 120000
    ): Order {
        return Order::create([
            'distributor_id' => $distributor->id,
            'user_id' => $admin->id,
            'oc_number' => $ocNumber,
            'contact_name' => 'Contacto Test',
            'contact_email' => 'contacto+'.$ocNumber.'@example.com',
            'company_name' => 'Empresa Test',
            'company_nit' => '900111222',
            'company_address' => 'Calle 10 # 20-30',
            'city' => 'Bogota',
            'phone' => '3000000000',
            'notes' => 'Orden de prueba',
            'status' => $status,
            'total_amount' => $totalAmount,
            'pdf_path' => null,
        ]);
    }
}
