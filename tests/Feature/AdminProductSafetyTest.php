<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Actions\UploadProductPhotoAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPhoto;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Categories\Models\Category;
use App\Modules\Inventory\Models\InventoryHold;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Deleting, creating and reordering photos without losing orders or work. */
class AdminProductSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_a_product_never_ordered_is_deleted_with_its_files(): void
    {
        $product = Product::factory()->create();
        Storage::disk('public')->put('products/photos/a.jpg', 'x');
        Storage::disk('public')->put('products/photos/a-small.webp', 'x');
        $product->photos()->create(['path' => 'products/photos/a.jpg', 'small_path' => 'products/photos/a-small.webp', 'is_primary' => true]);

        $this->delete(route('admin.products.destroy', $product))->assertRedirect()->assertSessionHas('status', 'Producto eliminado.');

        $this->assertModelMissing($product);
        Storage::disk('public')->assertDirectoryEmpty('products/photos');
    }

    public function test_an_ordered_or_held_product_stays_and_can_be_deactivated(): void
    {
        $sold = Product::factory()->create(['name' => 'Vendido']);
        OrderItem::factory()->create(['product_id' => $sold->id]);

        $this->followingRedirects()->delete(route('admin.products.destroy', $sold))->assertOk()
            ->assertSee('No se eliminó Vendido')
            ->assertSee('name="product_ids[]" value="'.$sold->id.'"', false);
        $this->assertModelExists($sold);
        $this->assertDatabaseHas('order_items', ['product_id' => $sold->id]);

        $held = $this->held(Product::factory()->create());
        $this->delete(route('admin.products.destroy', $held))->assertRedirect()->assertSessionHas('productsInOrders', [$held->id]);
        $this->assertModelExists($held);
    }

    public function test_deleting_several_removes_only_the_ones_never_ordered(): void
    {
        $sold = Product::factory()->create();
        OrderItem::factory()->create(['product_id' => $sold->id]);
        $free = Product::factory()->count(2)->create();

        $this->post(route('admin.products.bulk-action'), ['action' => 'delete', 'product_ids' => [$sold->id, ...$free->modelKeys()]])
            ->assertRedirect()
            ->assertSessionHas('status', '2 productos eliminados.')
            ->assertSessionHas('productsInOrders', [$sold->id]);

        $this->assertModelExists($sold);
        $this->assertModelMissing($free[0]);
        $this->assertModelMissing($free[1]);
    }

    public function test_a_variant_in_orders_is_hidden_instead_of_deleted(): void
    {
        $product = Product::factory()->create();
        $held = ProductVariant::factory()->create(['product_id' => $product->id, 'is_active' => true]);
        $unused = ProductVariant::factory()->create(['product_id' => $product->id, 'is_active' => true]);
        $this->held($product, $held);

        $this->put(route('admin.products.update', $product), $this->form($product))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertFalse((bool) $held->refresh()->is_active);
        $this->assertModelMissing($unused);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertDontSee('name="variants[0][value]"', false);
    }

    public function test_a_photo_that_cannot_be_stored_does_not_undo_or_repeat_the_product(): void
    {
        $this->mock(UploadProductPhotoAction::class)->shouldReceive('execute')->andThrow(new RuntimeException('R2 caído'));

        $this->post(route('admin.products.store'), [
            ...$this->form(new Product(['name' => 'Nuevo', 'sku' => 'NUEVO-1', 'category_id' => Category::factory()->create()->id, 'price' => 10, 'silver_price' => 11])),
            'stock' => 5,
            'photos' => [UploadedFile::fake()->image('frente.jpg')],
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.edit', Product::query()->where('sku', 'NUEVO-1')->sole()))
            ->assertSessionHas('warning', fn (string $text) => str_contains($text, 'Producto creado.') && str_contains($text, 'frente.jpg') && ! str_contains($text, 'R2'));
    }

    public function test_the_first_photo_is_the_main_one(): void
    {
        $product = Product::factory()->create();
        [$a, $b, $c] = collect(['a', 'b', 'c'])->map(fn (string $name, int $i): ProductPhoto => $product->photos()->create(['path' => $name.'.jpg', 'sort_order' => $i, 'is_primary' => $i === 0]))->all();
        $foreign = Product::factory()->create()->photos()->create(['path' => 'x.jpg', 'is_primary' => true]);

        $this->put(route('admin.products.update', $product), $this->form($product) + ['photo_order' => [$c->id, $foreign->id, $a->id]])->assertSessionHasNoErrors();

        // One uploaded meanwhile from another window goes last instead of disappearing.
        $this->assertSame([$c->id, $a->id, $b->id], $product->photos()->pluck('id')->all());
        $this->assertSame([$c->id], $product->photos()->where('is_primary', true)->pluck('id')->all());
        $this->assertTrue($foreign->refresh()->is_primary);

        // Clients that do not send the order keep it.
        $this->put(route('admin.products.update', $product), $this->form($product))->assertSessionHasNoErrors();
        $this->assertSame([$c->id, $a->id, $b->id], $product->photos()->pluck('id')->all());
    }

    public function test_an_inactive_product_does_not_offer_a_page_customers_cannot_open(): void
    {
        $product = Product::factory()->inactive()->create();

        $this->get(route('admin.products.edit', $product))->assertOk()->assertDontSee('Ver como cliente');
        $product->update(['is_active' => true]);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertSee('Ver como cliente');
    }

    private function held(Product $product, ?ProductVariant $variant = null): Product
    {
        InventoryHold::query()->create([
            'order_id' => Order::factory()->create()->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'inventory_key' => $variant ? 'variant:'.$variant->id : 'product:'.$product->id,
            'quantity' => 1,
            'status' => 'released',
        ]);

        return $product;
    }

    /** @return array<string, mixed> */
    private function form(Product $product): array
    {
        return $product->only(['name', 'sku', 'category_id', 'price', 'silver_price']) + ['is_active' => '1', 'has_variants' => '0'];
    }
}
