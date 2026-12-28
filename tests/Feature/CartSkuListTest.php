<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Orders\Models\CartItem;
use App\Modules\Orders\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CartSkuListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->product('EL-06', 5000);
        $this->product('714905078681', 5000);
        $this->actingAs(User::factory()->create(['distributor_id' => Distributor::factory()->silver()->create()->id]));
    }

    private function product(string $sku, ?int $stock, bool $active = true): Product
    {
        return Product::factory()->create(['sku' => $sku, 'price' => 50_000, 'stock' => $stock, 'is_active' => $active]);
    }

    private function send(string $list): TestResponse
    {
        app()->forgetInstance(CartService::class);

        return $this->post(route('cart.sku-list'), ['sku_list' => $list]);
    }

    /** @return array<string, int> */
    private function cart(): array
    {
        return CartItem::query()->join('products', 'products.id', '=', 'cart_items.product_id')
            ->orderBy('cart_items.id')->pluck('qty', 'sku')->map(fn ($qty): int => (int) $qty)->all();
    }

    /** @return array<string, array{string, int}> */
    public static function goodLines(): array
    {
        return [
            'space' => ['EL-06 10', 10],
            'excel' => ["EL-06\t10", 10],
            'excel with name in between' => ["EL-06\tElectrodos 5 x 5\t10", 10],
            'comma' => ['EL-06,10', 10],
            'semicolon' => ['EL-06; 10;', 10],
            'barcode and comma' => ['714905078681,100', 100],
            'no dash, lower case' => ['el06 10', 10],
            'by' => ['EL-06 x 10', 10],
            'by, together' => ['EL-06 x10', 10],
            'unit' => ['EL-06 10 unidades', 10],
            'thousands' => ['EL-06 1.500', 1500],
            'with headings' => ["SKU\tCantidad\r\nEL-06\t10\r\n\r\n", 10],
            'repeated' => ["EL-06 4\nEL-06 6", 10],
        ];
    }

    #[DataProvider('goodLines')]
    public function test_it_understands_typed_and_pasted_lines(string $list, int $qty): void
    {
        $this->send($list)->assertRedirect(route('cart.index'))
            ->assertSessionHas('sku_rejected', [])
            ->assertSessionHas('status', 'Se agregó 1 producto al carrito.');

        $this->assertSame([$qty], array_values($this->cart()));
    }

    public function test_the_cart_keeps_the_order_of_the_list(): void
    {
        $this->send("714905078681 1\nEL-06 1\n714905078681 5");

        DB::enableQueryLog();
        $items = $this->get(route('cart.index'))->viewData('items');

        $this->assertSame(['714905078681', 'EL-06'], $items->pluck('product.sku')->all());
        $this->assertNotEmpty(array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'from "cart_items"') && str_contains($query['query'], 'order by "id"')));
    }

    public function test_good_lines_are_added_and_the_others_stay_with_their_reason(): void
    {
        $this->product('CORTO', 3);
        $this->product('AGOTADO', 0);
        $this->product('RETIRADO', 10, active: false);
        $sized = $this->product('TALLAS', 10);
        ProductVariant::factory()->create(['product_id' => $sized->id, 'is_active' => true]);

        $reasons = [
            'NOEXISTE 5' => 'No encontramos este SKU en el catálogo.',
            'RETIRADO 1' => 'No encontramos este SKU en el catálogo.',
            'AGOTADO 1' => 'Agotado por ahora.',
            'CORTO 4' => 'Solo hay 3 disponibles.',
            'EL-06' => 'Falta la cantidad.',
            'EL-06 10 5000' => 'Deja solo el SKU y la cantidad.',
            'EL-06 0' => 'La cantidad debe estar entre 1 y 10.000.',
            'EL-06 20000' => 'La cantidad debe estar entre 1 y 10.000.',
            'EL-06 2,5' => 'Deja solo el SKU y la cantidad.',
            'hola' => 'Escribe el SKU y la cantidad.',
            'TALLAS 1' => 'Tiene varias opciones: elígela en su página.',
        ];

        $this->send(implode("\n", ['EL-06 2', ...array_keys($reasons), '714905078681 7', 'CORTO 2', 'CORTO 2']))
            ->assertSessionHas('status', 'Se agregaron 3 productos al carrito.')
            ->assertSessionHas('sku_rejected', function (array $rejected) use ($reasons): bool {
                $this->assertSame([...$reasons, 'CORTO 2' => 'Hay 3 disponibles y ya tienes 2 en el carrito.'], array_column($rejected, 'reason', 'text'));

                return true;
            });
        $this->assertSame(['EL-06' => 2, '714905078681' => 7, 'CORTO' => 2], $this->cart());

        $this->get(route('cart.index'))
            ->assertSee('Estas 12 líneas no se agregaron')
            ->assertSee("NOEXISTE 5\nRETIRADO 1", false)
            ->assertSee(route('products.show', $sized), false);
    }

    public function test_a_sku_that_could_be_two_products_is_not_guessed(): void
    {
        $this->product('EL06', 10);

        $this->send('el-06 1')->assertSessionHas('sku_rejected', fn (array $rejected): bool => count($rejected) === 1);
        $this->assertSame([], $this->cart());
    }

    public function test_the_box_is_open_when_the_cart_is_empty_and_folded_otherwise(): void
    {
        $this->get(route('cart.index'))->assertSee('<details class="sku-entry mt-4"  open >', false);
        $this->send('EL-06 1');
        $this->get(route('cart.index'));
        $this->get(route('cart.index'))->assertSee('Agregar por SKU')->assertDontSee('Estas 1');
        $this->assertStringNotContainsString('open >', (string) $this->get(route('cart.index'))->getContent());
    }

    public function test_empty_and_very_long_lists_are_refused_and_visitors_must_log_in(): void
    {
        $this->send(" \n ")->assertSessionHasErrors('sku_list');
        $this->send(implode("\n", array_fill(0, 201, 'EL-06 1')))->assertSessionHasErrors('sku_list');
        $this->assertSame([], $this->cart());

        auth()->logout();
        $this->send('EL-06 1')->assertRedirect(route('login'));
    }
}
