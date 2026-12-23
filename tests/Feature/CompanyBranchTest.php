<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Company\Models\CompanyBranch;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CompanyBranchTest extends TestCase
{
    use RefreshDatabase;

    private const NORTH = ['name' => 'Norte', 'address' => 'Carrera 9', 'city' => 'Medellín', 'department' => 'Antioquia'];

    private Distributor $company;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->company = Distributor::factory()->silver()->create([
            'name' => 'Fisio SAS', 'nit' => '900123456', 'address' => 'Calle 1', 'city' => 'Bogotá', 'department' => 'Cundinamarca',
            'phone' => '3001112233', 'contact_name' => 'Ana', 'contact_email' => 'ana@example.test',
        ]);
        $this->actingAs(User::factory()->create(['distributor_id' => $this->company->id]));
    }

    public function test_only_the_first_branch_is_suggested_for_the_orders(): void
    {
        $this->assertTrue($this->get(route('empresa.branches.create'))->assertSee('recibe Ana')->viewData('branch')->is_default);

        $this->branch();

        $this->assertFalse($this->get(route('empresa.branches.create'))->viewData('branch')->is_default);
    }

    public function test_the_default_can_be_moved_unticked_and_deleted(): void
    {
        $north = $this->branch(['is_default' => true]);
        $this->post(route('empresa.branches.store'), [...self::NORTH, 'name' => 'Sur', 'address' => 'Calle 5', 'is_default' => '1']);
        $south = CompanyBranch::query()->where('name', 'Sur')->sole();
        $this->assertSame([false, true], [$north->fresh()->is_default, $south->is_default]);
        $this->get(route('empresa.profile.edit'))->assertSee('Tus pedidos no usan esta dirección');

        $this->put(route('empresa.branches.update', $south), [...self::NORTH, 'is_default' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($south->fresh()->is_default);
        $this->get(route('empresa.branches.index'))->assertSee('data-no-default-branch', false);

        $this->patch(route('empresa.branches.set-default', $north));
        $this->get(route('empresa.branches.index'))->assertDontSee('data-no-default-branch', false);
        $this->delete(route('empresa.branches.destroy', $north))->assertSessionHas('status', fn ($text) => str_contains($text, 'dirección de tu empresa'));
        $this->assertDatabaseCount('company_branches', 1);
    }

    public function test_a_double_click_saves_one_branch(): void
    {
        $this->post(route('empresa.branches.store'), self::NORTH);
        $this->post(route('empresa.branches.store'), self::NORTH)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('company_branches', 1);
    }

    public function test_another_company_cannot_touch_a_branch(): void
    {
        $branch = $this->branch();
        $this->actingAs(User::factory()->create(['distributor_id' => Distributor::factory()->create()->id]));

        $this->put(route('empresa.branches.update', $branch), self::NORTH)->assertForbidden();
        $this->delete(route('empresa.branches.destroy', $branch))->assertForbidden();
    }

    public function test_checkout_starts_with_who_receives_at_the_branch(): void
    {
        $this->branch(['is_default' => true, 'contact_name' => 'Pedro', 'phone' => '3110000000']);
        $second = $this->branch(['name' => 'Sur', 'address' => 'Calle 5']);
        $this->fillCart();

        $delivery = $this->get(route('checkout.show'))->assertSee('data-contact="Pedro"', false)->viewData('delivery');

        $this->assertSame(['Pedro', '3110000000'], [$delivery->values['contact_name'], $delivery->values['phone']]);
        $this->assertSame(['name' => 'Ana', 'phone' => '3001112233'], $delivery->receivers[$second->id]);
    }

    public function test_a_new_address_is_saved_from_the_checkout_without_becoming_the_default(): void
    {
        $this->order(['save_address' => '1', 'address_name' => 'Bodega', 'contact_name' => 'Pedro'])->assertSessionHasNoErrors();

        $branch = CompanyBranch::query()->sole();
        $this->assertSame(['Bodega', 'Carrera 9', 'Antioquia', 'Pedro', null, false], [$branch->name, $branch->address, $branch->department, $branch->contact_name, $branch->phone, $branch->is_default]);

        $this->order(['save_address' => '1', 'address_name' => 'Otra vez', 'company_address' => 'carrera  9']);
        $this->assertDatabaseCount('company_branches', 1);
        $this->assertSame(2, Order::query()->count());
    }

    public function test_checkout_only_saves_when_asked_and_needs_a_name(): void
    {
        $this->order(['save_address' => '1'])->assertSessionHasErrors('address_name');
        $this->assertDatabaseCount('orders', 0);

        $this->order()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('company_branches', 0);
    }

    /** @param  array<string, mixed>  $changes */
    private function branch(array $changes = []): CompanyBranch
    {
        return $this->company->branches()->create([...self::NORTH, ...$changes]);
    }

    private function fillCart(): void
    {
        app()->forgetInstance(CartService::class);
        app(CartService::class)->clear();
        app(CartService::class)->add(Product::factory()->create(['price' => 50_000, 'stock' => 20, 'is_active' => true]), 3, 'unidad');
        app()->forgetInstance(CartService::class);
    }

    /** @param  array<string, mixed>  $changes */
    private function order(array $changes = []): TestResponse
    {
        $this->fillCart();
        $page = $this->get(route('checkout.show'));

        return $this->post(route('orders.store'), [
            'idempotency_key' => $page->viewData('checkoutKey'),
            'cart_fingerprint' => $page->viewData('cartFingerprint'),
            'contact_name' => 'Ana',
            'contact_email' => 'ana@example.test',
            'phone' => '3001112233',
            'company_address' => 'Carrera 9',
            'city' => 'Medellín',
            'department' => 'Antioquia',
            ...$changes,
        ]);
    }
}
