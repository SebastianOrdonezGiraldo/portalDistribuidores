<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAttributeValue;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Categories\Models\Category;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Visitors without a session can browse the catalog but must never receive a
 * price: not as text, not in hidden attributes, not in AJAX payloads.
 */
class GuestPriceVisibilityTest extends TestCase
{
    use RefreshDatabase;

    /** Distinctive amounts so any leak (formatted or raw) is easy to spot. */
    private const GOLD = 87654;

    private const SILVER = 91919;

    private const VARIANT_GOLD = 73737;

    private const VARIANT_SILVER = 77373;

    public function test_guest_catalog_lists_products_without_prices(): void
    {
        $product = $this->simpleProduct();

        $response = $this->get(route('catalog.index'))->assertOk();

        $response->assertSee($product->name);
        $response->assertSee('Inicia sesión para ver precios');
        $this->assertNoPrices($response);
        $response->assertDontSee('cart-add-btn', false);
    }

    public function test_guest_catalog_ajax_payload_has_no_prices(): void
    {
        $this->simpleProduct();

        $response = $this->get(
            route('catalog.index', ['list' => 'catalog']),
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'],
        )->assertOk();

        $this->assertNoPrices($response);
    }

    public function test_guest_product_page_shows_product_but_no_prices_or_purchase_form(): void
    {
        $product = $this->simpleProduct();

        $response = $this->get(route('products.show', $product))->assertOk();

        $response->assertSee($product->name);
        $response->assertSee('Precios exclusivos para distribuidores');
        $response->assertSee(route('login'), false);
        $response->assertDontSee('id="product-purchase-form"', false);
        $this->assertNoPrices($response);
    }

    public function test_guest_product_page_with_variants_leaks_no_variant_prices(): void
    {
        $product = $this->productWithVariant();

        $response = $this->get(route('products.show', $product))->assertOk();

        $response->assertSee($product->name);
        $response->assertDontSee('data-price-gold', false);
        $response->assertDontSee('data-price-silver', false);
        $this->assertNoPrices($response);
        $this->assertNoAmounts($response, [self::VARIANT_GOLD, self::VARIANT_SILVER]);
    }

    public function test_guest_related_products_ajax_payload_has_no_prices(): void
    {
        $product = $this->simpleProduct();
        Product::factory()->create([
            'category_id' => $product->category_id,
            'price' => self::GOLD,
            'silver_price' => self::SILVER,
            'is_active' => true,
        ]);

        $response = $this->get(
            route('products.show', ['product' => $product, 'list' => 'related']),
            ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'],
        )->assertOk();

        $this->assertNoPrices($response);
    }

    public function test_signed_in_distributor_still_sees_prices_and_can_buy(): void
    {
        $product = $this->simpleProduct();
        $user = User::factory()->create([
            'role' => UserRole::Distributor,
            'distributor_id' => Distributor::factory()->create()->id,
            'email_verified_at' => now(),
        ]);

        $catalog = $this->actingAs($user)->get(route('catalog.index'))->assertOk();
        $catalog->assertDontSee('Inicia sesión para ver precios');
        $this->assertTrue($this->containsAnyAmount($catalog, [self::GOLD, self::SILVER]));

        $page = $this->actingAs($user)->get(route('products.show', $product))->assertOk();
        $page->assertSee('id="product-purchase-form"', false);
        $page->assertDontSee('Precios exclusivos para distribuidores');
        $this->assertTrue($this->containsAnyAmount($page, [self::GOLD, self::SILVER]));
    }

    public function test_signed_in_admin_sees_the_list_price(): void
    {
        $product = $this->simpleProduct();
        $admin = User::factory()->admin()->create(['email_verified_at' => now()]);

        $this->actingAs($admin)
            ->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('$91.919');
    }

    private function simpleProduct(): Product
    {
        return Product::factory()->create([
            'category_id' => Category::factory()->create()->id,
            'name' => 'Producto Visible Sin Precio',
            'price' => self::GOLD,
            'silver_price' => self::SILVER,
            'stock' => 10,
            'is_active' => true,
        ]);
    }

    private function productWithVariant(): Product
    {
        $value = ProductAttributeValue::factory()->create();

        $product = Product::factory()->create([
            'category_id' => Category::factory()->create()->id,
            'name' => 'Producto Con Variante Sin Precio',
            'variant_attribute_id' => $value->product_attribute_id,
            'price' => self::GOLD,
            'silver_price' => self::SILVER,
            'stock' => 0,
            'is_active' => true,
        ]);

        ProductVariant::factory()->forProduct($product)->create([
            'product_attribute_value_id' => $value->id,
            'price' => self::VARIANT_GOLD,
            'silver_price' => self::VARIANT_SILVER,
            'stock' => 5,
        ]);

        return $product;
    }

    private function assertNoPrices(TestResponse $response): void
    {
        $this->assertNoAmounts($response, [self::GOLD, self::SILVER]);
    }

    /**
     * @param  list<int>  $amounts
     */
    private function assertNoAmounts(TestResponse $response, array $amounts): void
    {
        $this->assertFalse(
            $this->containsAnyAmount($response, $amounts),
            'A price reached a visitor without a session.',
        );
    }

    /**
     * Matches the amount formatted for display ($87.654) or raw (87654, 87654.00).
     *
     * @param  list<int>  $amounts
     */
    private function containsAnyAmount(TestResponse $response, array $amounts): bool
    {
        $content = (string) $response->getContent();

        foreach ($amounts as $amount) {
            if (str_contains($content, (string) $amount)
                || str_contains($content, number_format($amount, 0, ',', '.'))) {
                return true;
            }
        }

        return false;
    }
}
