<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Mail\DistributorAccountActivatedMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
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
            ->get('/admin/distributors?status=active&relation=with_users&q='.$token.'&sort=orders_desc&per_page=30');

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

        // The counters do not change with the search.
        $response->assertViewHas('tabs', fn (array $tabs) => $tabs['all']['count'] === 3 && $tabs['suspended']['count'] === 1);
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
            ->assertSee('Cuenta de acceso')
            ->assertSee('Cuenta Vinculada')
            ->assertSee('cuenta.vinculada@example.com')
            ->assertSee(route('admin.users.edit', $account), false);
    }

    public function test_admin_distributor_edit_tells_when_nobody_can_enter(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::create([
            'name' => 'Empresa Sin Cuenta',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get('/admin/distributors/'.$distributor->id.'/edit')
            ->assertOk()
            ->assertSee('Nadie de esta empresa puede entrar al portal todavía.')
            ->assertSee('Escribe y guarda el nombre y el correo del contacto');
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
