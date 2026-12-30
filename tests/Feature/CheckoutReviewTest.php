<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Company\Models\CompanyBranch;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\Cart\CartService;
use App\Modules\Orders\Support\UnitLabel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CheckoutReviewTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $distributor;

    private User $user;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->distributor = Distributor::factory()->silver()->create([
            'name' => 'Fisio SAS',
            'nit' => '900123456',
            'address' => 'Calle 1',
            'city' => 'Bogotá',
            'phone' => '3001112233',
            'contact_name' => 'Ana',
            'contact_email' => 'ana@example.test',
        ]);
        $this->user = User::factory()->create(['distributor_id' => $this->distributor->id]);
        $this->product = Product::factory()->create(['name' => 'Balon Grande', 'price' => 50_000, 'stock' => 20, 'is_active' => true]);

        $this->actingAs($this->user);
        app(CartService::class)->add($this->product, 3, 'unidad');
        app()->forgetInstance(CartService::class);
    }

    public function test_delivery_is_open_until_the_department_is_known(): void
    {
        $this->checkout()->assertSee('data-checkout-delivery  open', false);

        $this->pastOrder('bogota', 'Cundinamarca');

        $delivery = $this->checkout()->assertDontSee('data-checkout-delivery  open', false)->viewData('delivery');
        $this->assertTrue($delivery->complete);
        $this->assertSame('Cundinamarca', $delivery->values['department']);
    }

    public function test_department_comes_from_the_latest_order_to_the_same_city_only(): void
    {
        $this->pastOrder('Medellín', 'Antioquia');
        $this->assertSame('', $this->checkout()->viewData('delivery')->values['department']);

        $this->pastOrder('Bogotá', 'Boyacá');
        $this->pastOrder('Bogotá', 'Cundinamarca');
        $this->pastOrder('Bogotá', 'No existe');
        $this->assertSame('Cundinamarca', $this->checkout()->viewData('delivery')->values['department']);
    }

    public function test_another_company_never_lends_its_department(): void
    {
        $this->pastOrder('Bogotá', 'Cundinamarca', Distributor::factory()->create());

        $this->assertSame('', $this->checkout()->viewData('delivery')->values['department']);
    }

    public function test_default_branch_fills_address_city_and_department(): void
    {
        $branch = $this->branch('Norte', 'Carrera 9', 'Medellín');
        $this->pastOrder('Medellín', 'Antioquia');

        $response = $this->checkout()->assertSee('data-department="Antioquia"', false);
        $delivery = $response->viewData('delivery');

        $this->assertSame($branch->id, $delivery->selectedBranchId);
        $this->assertSame(
            ['Carrera 9', 'Medellín', 'Antioquia'],
            [$delivery->values['company_address'], $delivery->values['city'], $delivery->values['department']],
        );
    }

    public function test_complete_branch_leaves_nothing_to_fill_in_checkout(): void
    {
        $data = ['name' => 'Norte', 'address' => 'Carrera 9', 'city' => 'Medellín', 'is_default' => '1'];

        $this->post(route('empresa.branches.store'), $data)->assertSessionHasErrors('department');
        $this->post(route('empresa.branches.store'), [...$data, 'department' => 'No existe'])->assertSessionHasErrors('department');
        $this->post(route('empresa.branches.store'), ['name' => 'Vacía'])->assertSessionHasErrors(['address', 'city', 'department']);
        $this->assertSame(0, CompanyBranch::query()->count());

        $this->post(route('empresa.branches.store'), [...$data, 'department' => 'Antioquia'])->assertSessionHasNoErrors();

        // The branch's own department wins over an older order to that city.
        $this->pastOrder('Medellín', 'Caldas');
        $delivery = $this->checkout()->assertDontSee('data-checkout-delivery  open', false)->viewData('delivery');

        $this->assertTrue($delivery->complete);
        $this->assertSame('Antioquia', $delivery->values['department']);
    }

    public function test_complete_profile_leaves_nothing_to_fill_without_branches(): void
    {
        $this->pastOrder('Bogotá', 'Boyacá');
        $this->put(route('empresa.profile.update'), [
            'name' => 'Fisio SAS', 'nit' => '900123456', 'address' => 'Calle 1', 'city' => 'Bogotá', 'department' => 'Cundinamarca',
            'phone' => '3001112233', 'contact_email' => 'ana@example.test', 'contact_name' => 'Ana',
        ])->assertSessionHasNoErrors();
        $this->get(route('empresa.profile.edit'))->assertSee('<option value="Cundinamarca" selected>', false);

        auth()->user()->refresh();
        $delivery = $this->checkout()->viewData('delivery');
        $this->assertTrue($delivery->complete);
        $this->assertSame('Cundinamarca', $delivery->values['department']);

        // A default branch in another city does not borrow the profile's department.
        $this->branch('Norte', 'Carrera 9', 'Medellín');
        $this->assertSame('', $this->checkout()->viewData('delivery')->values['department']);
    }

    public function test_older_branch_without_department_asks_to_be_completed(): void
    {
        $branch = $this->branch('Norte', 'Carrera 9', 'Medellín');

        $this->get(route('empresa.branches.index'))->assertSee('Completa los datos de entrega');

        $this->put(route('empresa.branches.update', $branch), [
            'name' => 'Norte', 'address' => 'Carrera 9', 'city' => 'Medellín', 'department' => 'Antioquia',
        ])->assertSessionHasNoErrors();

        $this->get(route('empresa.branches.index'))->assertSee('Medellín, Antioquia')->assertDontSee('Completa los datos de entrega');
        $this->get(route('empresa.branches.edit', $branch))->assertOk()->assertSee('<option value="Antioquia" selected>', false);
    }

    public function test_typed_address_survives_a_validation_error_despite_the_default_branch(): void
    {
        $this->branch('Norte', 'Carrera 9', 'Medellín');
        $page = $this->checkout();

        $this->from(route('checkout.show'))->post(route('orders.store'), [
            'idempotency_key' => $page->viewData('checkoutKey'),
            'cart_fingerprint' => $page->viewData('cartFingerprint'),
            'checkout_intent' => 'pay',
            'payment_method' => 'nequi',
            'company_name' => 'Fisio SAS',
            'company_nit' => '900123456',
            'contact_name' => 'Ana',
            'contact_email' => 'ana@example.test',
            'phone' => '3001112233',
            'company_address' => 'Bodega escrita a mano',
            'city' => 'Cali',
            'department' => '',
        ])->assertRedirect(route('checkout.show'))->assertSessionHasErrors('department');

        $this->assertSame(0, Order::query()->count());

        $delivery = $this->checkout()
            ->assertSee('value="Bodega escrita a mano"', false)
            ->assertSee('data-checkout-delivery  open', false)
            ->assertSee('Confirmar pedido</button>', false)
            ->viewData('delivery');

        $this->assertNull($delivery->selectedBranchId);
        $this->assertSame('Cali', $delivery->values['city']);
    }

    public function test_missing_stock_is_told_before_sending(): void
    {
        $this->checkout()->assertDontSee('No hay suficientes unidades')->assertSee('data-checkout-confirm', false);

        $this->product->update(['stock' => 2]);
        $this->checkout()
            ->assertSee('No hay suficientes unidades para enviar este pedido')
            ->assertSee('pediste 3 y ahora hay 2')
            ->assertSee('Ajustar en el carrito')
            ->assertDontSee('data-checkout-confirm', false);

        $this->product->update(['stock' => 0]);
        $this->checkout()->assertSee('se agotó');
    }

    public function test_units_agree_with_the_quantity(): void
    {
        $this->checkout()->assertSee('3 unidades')->assertDontSee('3 unidad<', false);

        $this->assertSame('1 unidad', UnitLabel::format(1, 'unidades'));
        $this->assertSame('21 unidades', UnitLabel::format(21, 'Unidad'));
        $this->assertSame('1.200 unidades', UnitLabel::format(1200, null));
        $this->assertSame('2 caja', UnitLabel::format(2, 'caja'));
    }

    public function test_a_price_change_is_confirmed_before_creating_the_order(): void
    {
        $page = $this->checkout();
        $data = [
            'idempotency_key' => $page->viewData('checkoutKey'),
            'cart_fingerprint' => $page->viewData('cartFingerprint'),
            'checkout_intent' => 'quote',
            'company_name' => 'Fisio SAS',
            'company_nit' => '900123456',
            'contact_name' => 'Ana',
            'contact_email' => 'ana@example.test',
            'phone' => '3001112233',
            'company_address' => 'Bodega escrita a mano',
            'city' => 'Cali',
            'department' => 'Valle del Cauca',
            'notes' => 'Entregar en la tarde',
        ];
        $this->product->update(['price' => 60_000, 'silver_price' => 70_000]);
        app()->forgetInstance(CartService::class);

        $this->post(route('orders.store'), $data)->assertRedirect(route('checkout.show'));
        $this->assertSame(0, Order::query()->count());
        app()->forgetInstance(CartService::class);

        // What the customer typed is still there and the new total is on screen.
        $page = $this->checkout()
            ->assertSee('los precios de tu carrito cambiaron')
            ->assertSee('Bodega escrita a mano')
            ->assertSee('Entregar en la tarde')
            ->assertSee('$210.000');
        app()->forgetInstance(CartService::class);

        $this->post(route('orders.store'), [...$data, 'cart_fingerprint' => $page->viewData('cartFingerprint')])->assertSessionHasNoErrors();
        $this->assertSame(210_000.0, (float) Order::query()->sole()->total_amount);
    }

    private function checkout(): TestResponse
    {
        return $this->get(route('checkout.show'))->assertOk();
    }

    private function branch(string $name, string $address, string $city): CompanyBranch
    {
        return CompanyBranch::create([
            'distributor_id' => $this->distributor->id,
            'name' => $name,
            'address' => $address,
            'city' => $city,
            'is_default' => true,
        ]);
    }

    private function pastOrder(string $city, string $department, ?Distributor $distributor = null): void
    {
        Order::factory()->create([
            'distributor_id' => ($distributor ?? $this->distributor)->id,
            'user_id' => $this->user->id,
            'city' => $city,
            'department' => $department,
        ]);
    }
}
