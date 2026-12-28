<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Models\Cart;
use App\Modules\Orders\Models\CartItem;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A product at $0 is a price nobody has set yet, never a free product. */
class UnpricedProductTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $distributor;

    private User $customer;

    private Product $unpriced;

    protected function setUp(): void
    {
        parent::setUp();

        $this->distributor = Distributor::factory()->silver()->create(['commercial_advisor_id' => CommercialAdvisor::factory()]);
        $this->customer = User::factory()->create(['distributor_id' => $this->distributor->id]);
        $this->unpriced = Product::factory()->withPrice(0)->create(['name' => 'Camilla sin precio', 'sku' => 'SIN-01', 'stock' => 10]);
        $this->actingAs($this->customer);
    }

    public function test_the_catalog_and_the_product_page_send_the_customer_to_the_advisor(): void
    {
        $this->get(route('catalog.index'))->assertOk()
            ->assertSee('Consulta el precio con tu asesor')
            ->assertSee('Preguntar precio')
            ->assertDontSee('$0');
        $this->get(route('products.show', $this->unpriced))->assertOk()
            ->assertSee('data-ask-price', false)
            ->assertDontSee('name="qty"', false);
    }

    public function test_it_cannot_enter_the_cart_by_any_way(): void
    {
        $this->post(route('cart.store'), ['product_id' => $this->unpriced->id, 'qty' => 1]);
        $this->post(route('cart.sku-list'), ['sku_list' => 'SIN-01 2']);

        $order = Order::factory()->forDistributor($this->distributor)->create();
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $this->unpriced->id]);
        $this->post(route('empresa.orders.reorder', $order))->assertRedirect();

        $this->assertSame(0, CartItem::query()->count());
    }

    public function test_a_product_that_loses_its_price_leaves_the_total_and_blocks_the_order(): void
    {
        $priced = Product::factory()->withPrice(5000)->create(['stock' => 10]);
        $this->unpriced->update(['price' => 1000, 'silver_price' => 1000]);
        $this->post(route('cart.store'), ['product_id' => $priced->id, 'qty' => 1]);
        $this->post(route('cart.store'), ['product_id' => $this->unpriced->id, 'qty' => 3]);
        $this->unpriced->update(['price' => 0, 'silver_price' => 0]);

        $this->assertSame(2, Cart::query()->sole()->items()->count());
        $this->get(route('cart.index'))->assertOk()
            ->assertSee('Camilla sin precio')
            ->assertSee('consulta el precio con tu asesor')
            ->assertViewHas('items', fn ($items) => $items->count() === 1);
        $this->assertSame(5000.0, (float) app(CartService::class)->total());
    }

    public function test_a_missing_oro_price_only_stops_oro_customers(): void
    {
        $this->unpriced->update(['price' => 0, 'silver_price' => 8000]);

        $this->post(route('cart.store'), ['product_id' => $this->unpriced->id, 'qty' => 1]);
        $this->assertSame(1, CartItem::query()->count());

        $gold = User::factory()->create(['distributor_id' => Distributor::factory()->gold()->create()->id]);
        $this->actingAs($gold)->post(route('cart.store'), ['product_id' => $this->unpriced->id, 'qty' => 1]);
        $this->assertSame(1, CartItem::query()->count());
    }

    public function test_the_admin_cannot_add_it_to_an_order(): void
    {
        $product = Product::factory()->withPrice(5000)->create(['stock' => 10]);
        $order = Order::factory()->forDistributor($this->distributor)->create();
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'qty' => 1, 'price_each' => 5000, 'subtotal' => 5000]);

        $this->actingAs(User::factory()->admin()->create())->put(route('admin.orders.update', $order), [
            'contact_name' => 'Ana', 'contact_email' => 'ana@example.test', 'phone' => '3005550000',
            'company_name' => 'Clínica', 'company_nit' => '9001234567', 'company_address' => 'Calle 1', 'city' => 'Bogotá', 'department' => 'Bogotá D.C.',
            'items' => [['id' => $item->id, 'qty' => 1, 'unit_label' => 'unidades']],
            'new_items' => [['catalog_ref' => 'p:'.$this->unpriced->id, 'qty' => 1, 'unit_label' => 'unidades']],
        ])->assertSessionHasErrors();

        $this->assertDatabaseMissing('order_items', ['product_id' => $this->unpriced->id]);
    }
}
