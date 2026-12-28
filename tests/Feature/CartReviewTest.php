<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Models\CartItem;
use App\Modules\Orders\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartReviewTest extends TestCase
{
    use RefreshDatabase;

    private Product $kept;

    private Product $withdrawn;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kept = Product::factory()->create(['name' => 'Balon Vigente', 'price' => 50_000, 'stock' => 20, 'is_active' => true]);
        $this->withdrawn = Product::factory()->create(['name' => 'Banda Retirada', 'sku' => 'RET-1', 'price' => 50_000, 'stock' => 20, 'is_active' => true]);

        $this->actingAs(User::factory()->create(['distributor_id' => Distributor::factory()->silver()->create()->id]));

        $cart = app(CartService::class);
        $cart->add($this->kept, 1);
        $cart->add($this->withdrawn, 2);
        app()->forgetInstance(CartService::class);
    }

    public function test_cart_and_checkout_say_which_products_left_the_catalog(): void
    {
        $this->get(route('cart.index'))->assertOk()->assertDontSee('ya no está disponible');

        $this->withdrawn->update(['is_active' => false]);

        foreach (['cart.index', 'checkout.show'] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertSee('Un producto ya no está disponible y no va en este pedido')
                ->assertSee('Banda Retirada · SKU RET-1 · 2 unidades');
        }

        $this->patch(route('cart.update'), ['quantities' => [$this->withdrawn->id.'-0' => 0]])->assertRedirect();

        $this->assertSame([$this->kept->id], CartItem::query()->pluck('product_id')->all());
        $this->get(route('cart.index'))->assertDontSee('ya no está disponible');
    }

    public function test_notice_is_shown_even_when_nothing_else_is_left(): void
    {
        Product::query()->update(['is_active' => false]);

        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('2 productos ya no están disponibles')
            ->assertSee('Tu carrito está listo para empezar');
    }

    public function test_cart_counts_units_in_spanish_and_links_to_the_product(): void
    {
        $this->get(route('cart.index'))
            ->assertSee('2 productos')
            ->assertSee('3 unidades')
            ->assertDontSee('unidads')
            ->assertSee('20 disponibles')
            ->assertSee('href="'.route('products.show', $this->kept).'"', false)
            ->assertSee('data-confirm="Se quitarán todos los productos', false);
    }

    public function test_line_warns_when_stock_dropped_below_the_cart(): void
    {
        $this->withdrawn->update(['stock' => 1]);
        $this->get(route('cart.index'))->assertSee('Pediste 2 y ahora hay 1. Ajusta la cantidad para continuar.');

        $this->withdrawn->update(['stock' => 0]);
        $this->get(route('cart.index'))->assertSee('Se agotó. Quítalo para continuar con el pedido.');
    }
}
