<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Enums\PriceChangeSource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPriceChange;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminProductPricesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Laura Admin']);
        $this->actingAs($this->admin);
    }

    public function test_both_prices_are_edited_from_the_list_with_thousands_separators(): void
    {
        $product = $this->product(40000, 42000);

        $this->get(route('admin.products.index'))->assertOk()->assertSee('value="40.000"', false)->assertSee('value="42.000"', false);
        $this->patchJson(route('admin.products.prices', $product), ['price' => '45.000', 'silver_price' => '$50.500,50'])
            ->assertOk()->assertExactJson(['message' => 'Precios guardados.', 'issue' => null]);
        $this->assertSame(['45000.00', '50500.50'], [$product->refresh()->price, $product->silver_price]);

        $this->patchJson(route('admin.products.prices', $product), ['price' => '45000', 'silver_price' => '30000'])
            ->assertOk()->assertJson(['issue' => 'Plata está más barato que Oro']);
        $this->patch(route('admin.products.prices', $product), ['price' => '1', 'silver_price' => '2'])->assertRedirect();
    }

    public function test_an_unreadable_or_forbidden_price_changes_nothing(): void
    {
        $product = $this->product(40000, 42000);

        foreach (['', 'mucho', '-5', '1.2.3'] as $wrong) {
            $this->patchJson(route('admin.products.prices', $product), ['price' => $wrong, 'silver_price' => '50000'])->assertUnprocessable();
        }

        $variant = ProductVariant::factory()->create(['product_id' => $this->product(1000, 1100)->id, 'price' => 1000, 'silver_price' => 1100, 'is_active' => true]);
        $this->patchJson(route('admin.products.prices', $variant->product), ['price' => '5', 'silver_price' => '6'])->assertUnprocessable();

        $this->actingAs(User::factory()->create())->patchJson(route('admin.products.prices', $product), ['price' => '1', 'silver_price' => '2'])->assertForbidden();
        $this->assertSame('40000.00', $product->refresh()->price);
    }

    public function test_manual_stock_is_saved_from_the_list(): void
    {
        $product = $this->product(1000, 1100);

        $this->patchJson(route('admin.products.stock', $product), ['stock' => '1.250'])->assertOk()->assertJson(['message' => 'Stock guardado.']);
        $this->assertSame(1250.0, (float) $product->refresh()->stock);
    }

    public function test_the_tab_lists_active_products_with_missing_or_inverted_prices(): void
    {
        $wrong = [$this->product(0, 0), $this->product(0, 5000), $this->product(5000, 0), $this->product(5000, 4000)];
        $this->product(5000, 5000);
        $this->product(5000, 6000);
        $this->product(0, 0)->update(['is_active' => false]);
        $withOptions = $this->product(0, 0);
        ProductVariant::factory()->create(['product_id' => $withOptions->id, 'price' => 100, 'silver_price' => 110, 'is_active' => true]);
        $wrong[] = $wrongOption = $this->product(100, 110);
        ProductVariant::factory()->create(['product_id' => $wrongOption->id, 'price' => 100, 'silver_price' => 0, 'is_active' => true]);

        $this->get(route('admin.products.index', ['price' => 'review']))->assertOk()
            ->assertSee('Precios por revisar')
            ->assertSee('Plata está más barato que Oro')
            ->assertSee('Sin precio: no se puede pedir')
            ->assertViewHas('products', fn ($products) => $products->pluck('id')->sort()->values()->all() === collect($wrong)->pluck('id')->sort()->values()->all());
    }

    public function test_tabs_count_what_each_one_shows_whatever_is_open(): void
    {
        $this->product(10, 11);
        $this->product(10, 11);
        $this->product(10, 11)->update(['is_active' => false]);

        foreach ([[], ['status' => 'inactive'], ['status' => 'active']] as $query) {
            $this->get(route('admin.products.index', $query))->assertOk()->assertViewHas('tabs', fn ($tabs) => [$tabs['all']['count'], $tabs['active']['count'], $tabs['inactive']['count']] === [3, 2, 1]
                && $tabs->filter(fn ($tab) => $tab['current'])->count() === 1);
        }
    }

    public function test_the_history_says_who_changed_what_from_where(): void
    {
        $product = $this->product(40000, 42000);
        $this->assertSame(1, $product->priceChanges()->count());

        $this->patchJson(route('admin.products.prices', $product), ['price' => '45.000', 'silver_price' => '42.000'])->assertOk();
        $this->patchJson(route('admin.products.prices', $product), ['price' => '45.000', 'silver_price' => '42.000'])->assertOk();
        $product->refresh()->update(['name' => 'Otro nombre']);
        $this->put(route('admin.products.update', $product), $this->form($product, ['price' => '45.000', 'silver_price' => '60.000']))->assertSessionHasNoErrors();

        [$editor, $list] = $product->priceChanges()->get()->all();
        $this->assertSame(3, $product->priceChanges()->count());
        $this->assertSame([PriceChangeSource::QuickEdit, '40000.00', '45000.00', 'Laura Admin'], [$list->source, $list->previous_price, $list->new_price, $list->user_name]);
        $this->assertSame([PriceChangeSource::Editor, '42000.00', '60000.00'], [$editor->source, $editor->previous_silver_price, $editor->new_silver_price]);

        $this->get(route('admin.products.edit', $product))->assertOk()->assertSeeInOrder(['Historial de precios', '$42.000', '$60.000', 'Laura Admin', 'Edición', '$40.000', '$45.000', 'Listado']);

        // The history stays when the account is deleted, and leaves with the product.
        $name = $this->admin->name;
        $this->admin->delete();
        $this->assertSame($name, $list->refresh()->user_name);
        $product->delete();
        $this->assertSame(0, ProductPriceChange::query()->count());
    }

    public function test_the_editor_accepts_thousands_separators_also_in_variants(): void
    {
        $product = $this->product(1000, 1100);

        $this->put(route('admin.products.update', $product), $this->form($product, [
            'has_variants' => '1',
            'new_variant_attribute_name' => 'Talla',
            'variants' => [['value' => 'M', 'price' => '45.000', 'silver_price' => '48.500', 'stock' => '1.000']],
        ]))->assertSessionHasNoErrors();

        $variant = $product->variants()->sole();
        $this->assertSame(['45000.00', '48500.00', 1000.0], [$variant->price, $variant->silver_price, (float) $variant->stock]);
        $this->assertSame('M', ProductPriceChange::query()->whereNotNull('product_variant_id')->sole()->variant_label);
        $this->get(route('admin.products.edit', $product))->assertOk()->assertSee('value="48.500"', false);
        $this->get(route('admin.products.index'))->assertOk()->assertSee('1 variante');
    }

    private function product(float $gold, float $silver): Product
    {
        return Product::factory()->create(['price' => $gold, 'silver_price' => $silver, 'is_active' => true]);
    }

    /** @return array<string, mixed> */
    private function form(Product $product, array $changes): array
    {
        return [...$product->only(['name', 'sku', 'category_id', 'price', 'silver_price', 'stock']), 'is_active' => '1', ...$changes];
    }
}
