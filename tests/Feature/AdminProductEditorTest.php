<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Http\Controllers\ProductAdminController;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Actions\UpdateProductAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAttribute;
use App\Modules\Catalog\Models\ProductAttributeValue;
use App\Modules\Catalog\Services\ProductVariantSyncService;
use App\Modules\Catalog\Support\ProductUploadLimits;
use App\Modules\Categories\Models\Category;
use App\Modules\Documents\Models\DocumentDownload;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Services\Cart\CartService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminProductEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_check_sku_availability(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-EDITOR-001');

        $this->actingAs($admin)
            ->get('/admin/products/check-sku?sku=SKU-EDITOR-001')
            ->assertOk()
            ->assertJson(['available' => false]);

        $this->actingAs($admin)
            ->get('/admin/products/check-sku?sku=SKU-EDITOR-NEW')
            ->assertOk()
            ->assertJson(['available' => true]);

        $this->actingAs($admin)
            ->get('/admin/products/check-sku?sku=SKU-EDITOR-001&ignore='.$product->id)
            ->assertOk()
            ->assertJson(['available' => true]);
    }

    public function test_admin_can_choose_redirect_after_updating_product(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-REDIRECT-001');

        $basePayload = [
            'name' => 'Producto Redirect',
            'brand' => 'Marca Redirect',
            'sku' => 'SKU-REDIRECT-001',
            'description' => 'Edicion de prueba',
            'category_id' => $category->id,
            'price' => 12345,
            'stock' => 10,
            'is_active' => 1,
        ];

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->put('/admin/products/'.$product->id, array_merge($basePayload, ['after_save' => 'save', '_token' => 'test-token']))
            ->assertRedirect('/admin/products/'.$product->id.'/edit');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'brand' => 'Marca Redirect',
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->put('/admin/products/'.$product->id, array_merge($basePayload, ['after_save' => 'stay', '_token' => 'test-token']))
            ->assertRedirect('/admin/products/'.$product->id.'/edit');

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->put('/admin/products/'.$product->id, array_merge($basePayload, ['after_save' => 'index', '_token' => 'test-token']))
            ->assertRedirect('/admin/products');
    }

    public function test_contapyme_managed_stock_is_read_only_in_admin_editor_and_endpoints(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'CB-08');
        $product->forceFill([
            'stock' => 1565,
            'stock_synced_at' => now(),
            'stock_sync_status' => 'synced',
        ])->save();

        $this->actingAs($admin)
            ->get('/admin/products/'.$product->id.'/edit')
            ->assertOk()
            ->assertSee('Gestionado por ContaPyme')
            ->assertSee('disabled');

        $this->actingAs($admin)
            ->get('/admin/products')
            ->assertOk()
            ->assertSee('Gestionado por ContaPyme')
            ->assertDontSee('stock-product-'.$product->id);

        $payload = [
            'name' => 'Producto Editor actualizado',
            'sku' => 'CB-08',
            'description' => 'Producto sincronizado',
            'category_id' => $category->id,
            'price' => 77777,
            'stock' => 1,
            'is_active' => 1,
        ];

        $this->actingAs($admin)
            ->put('/admin/products/'.$product->id, $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('stock');

        $this->actingAs($admin)
            ->patch('/admin/products/'.$product->id.'/stock', ['stock' => 1])
            ->assertRedirect()
            ->assertSessionHasErrors('stock');

        $fresh = $product->fresh();
        $this->assertSame(1565.0, (float) $fresh->stock);
        $this->assertSame(10000.0, (float) $fresh->price);
    }

    public function test_contapyme_product_can_update_price_without_submitting_stock(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'CB-PRICE-001');
        $product->forceFill([
            'price' => 10000,
            'stock' => 1565,
            'stock_synced_at' => now(),
            'stock_sync_status' => 'synced',
        ])->save();

        $distributor = Distributor::factory()->gold()->create();
        $distributorUser = User::factory()->create(['distributor_id' => $distributor->id]);

        $this->actingAs($admin)
            ->put('/admin/products/'.$product->id, [
                'name' => 'Producto ContaPyme precio',
                'sku' => 'CB-PRICE-001',
                'description' => 'Precio editable',
                'category_id' => $category->id,
                'price' => 25000,
                'silver_price' => 26000,
                'is_active' => 1,
                'has_variants' => 0,
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $product->refresh();
        $this->assertSame(25000.0, (float) $product->price);
        $this->assertSame(26000.0, (float) $product->silver_price);
        $this->assertSame(1565.0, (float) $product->stock);
        $this->assertSame('synced', $product->stock_sync_status);

        $this->actingAs($distributorUser);
        $cart = app(CartService::class);
        $cart->add($product, 1);

        $this->assertSame(25000.0, $cart->items()->firstOrFail()['unit_price']);
    }

    public function test_contapyme_product_with_variants_can_update_variant_prices_without_changing_stock(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProductWithVariants($category, 'CB-VAR-PRICE', [10, 20]);
        $product->forceFill([
            'stock_synced_at' => now(),
            'stock_sync_status' => 'synced',
        ])->save();

        $variants = $product->variants()->orderBy('sort_order')->get();
        $this->assertCount(2, $variants);

        $payload = [
            'name' => $product->name,
            'sku' => $product->sku,
            'description' => $product->description,
            'category_id' => $category->id,
            'is_active' => 1,
            'has_variants' => 1,
            'variant_attribute_id' => $product->variant_attribute_id,
            'variants' => [
                [
                    'value' => $variants[0]->attributeValue?->value,
                    'price' => 22000,
                    'silver_price' => 24000,
                ],
                [
                    'value' => $variants[1]->attributeValue?->value,
                    'price' => 33000,
                    'silver_price' => 35000,
                ],
            ],
        ];

        $this->actingAs($admin)
            ->put('/admin/products/'.$product->id, $payload)
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $product->refresh();
        $updatedVariants = $product->variants()->orderBy('sort_order')->get();

        $this->assertSame(22000.0, (float) $updatedVariants[0]->price);
        $this->assertSame(33000.0, (float) $updatedVariants[1]->price);
        $this->assertSame(24000.0, (float) $updatedVariants[0]->silver_price);
        $this->assertSame(35000.0, (float) $updatedVariants[1]->silver_price);
        $this->assertSame(10.0, (float) $updatedVariants[0]->stock);
        $this->assertSame(20.0, (float) $updatedVariants[1]->stock);
        $this->assertSame(22000.0, (float) $product->price);
        $this->assertSame(30.0, (float) $product->stock);

        $distributor = Distributor::factory()->gold()->create();
        $distributorUser = User::factory()->create(['distributor_id' => $distributor->id]);
        $this->actingAs($distributorUser);

        $cart = app(CartService::class);
        $cart->add($product, 1, 'unidad', $updatedVariants[1]);

        $this->assertSame(33000.0, $cart->items()->firstOrFail()['unit_price']);
    }

    /**
     * The editor locks the parent product before syncing variants, like checkout
     * (product, then variants): an edit that leaves the parent unchanged must not
     * write variants first and the parent aggregate afterwards.
     */
    public function test_editing_variants_locks_the_parent_product_before_writing_variants(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProductWithVariants($category, 'VAR-LOCK-ORDER', [5, 5]);
        $variants = $product->variants()->orderBy('sort_order')->get();
        $events = [];

        DB::listen(function (QueryExecuted $query) use (&$events): void {
            if (DB::transactionLevel() === 0) {
                return;
            }

            $frames = collect(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));
            $fromEditor = $frames->contains(fn (array $frame): bool => ($frame['class'] ?? null) === ProductAdminController::class)
                && ! $frames->contains(fn (array $frame): bool => in_array($frame['class'] ?? null, [UpdateProductAction::class, ProductVariantSyncService::class], true));

            if ($fromEditor && str_starts_with($query->sql, 'select * from "products" where "products"."id" = ?')) {
                $events[] = 'lock parent';
            } elseif (preg_match('/^(update|insert into) "product_variants"/', $query->sql) === 1) {
                $events[] = 'write variant';
            }
        });

        $this->actingAs($admin)
            ->put('/admin/products/'.$product->id, [
                'name' => $product->name,
                'sku' => $product->sku,
                'description' => $product->description,
                'category_id' => $category->id,
                'price' => (float) $product->price,
                'is_active' => 1,
                'has_variants' => 1,
                'variant_attribute_id' => $product->variant_attribute_id,
                'variants' => [
                    ['value' => $variants[0]->attributeValue?->value, 'price' => (float) $variants[0]->price, 'stock' => 7],
                    ['value' => $variants[1]->attributeValue?->value, 'price' => (float) $variants[1]->price, 'stock' => 5],
                ],
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $this->assertSame(['lock parent', 'write variant'], array_values(array_unique($events)));
        $this->assertSame(12.0, (float) $product->fresh()->stock);
    }

    public function test_changing_only_parent_price_does_not_change_client_variant_price(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProductWithVariants($category, 'VAR-PARENT-PRICE', [5, 5]);
        $variants = $product->variants()->orderBy('sort_order')->get();

        $this->actingAs($admin)
            ->put('/admin/products/'.$product->id, [
                'name' => $product->name,
                'sku' => $product->sku,
                'description' => $product->description,
                'category_id' => $category->id,
                'price' => 99999,
                'is_active' => 1,
                'has_variants' => 1,
                'variant_attribute_id' => $product->variant_attribute_id,
                'variants' => [
                    [
                        'value' => $variants[0]->attributeValue?->value,
                        'price' => (float) $variants[0]->price,
                        'stock' => (float) $variants[0]->stock,
                    ],
                    [
                        'value' => $variants[1]->attributeValue?->value,
                        'price' => (float) $variants[1]->price,
                        'stock' => (float) $variants[1]->stock,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionDoesntHaveErrors();

        $product->refresh();
        $this->assertSame((float) $variants[0]->price, (float) $product->price);

        $distributor = Distributor::factory()->gold()->create();
        $distributorUser = User::factory()->create(['distributor_id' => $distributor->id]);
        $this->actingAs($distributorUser);

        $cart = app(CartService::class);
        $cart->add($product->fresh(), 1, 'unidad', $variants[0]->fresh());

        $this->assertSame((float) $variants[0]->price, $cart->items()->firstOrFail()['unit_price']);
        $this->assertNotSame(99999.0, $cart->items()->firstOrFail()['unit_price']);
    }

    public function test_admin_update_flow_preserves_listing_context_when_present(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-REDIRECT-CONTEXT-001');

        $basePayload = [
            'name' => 'Producto Redirect Context',
            'brand' => 'Marca Redirect Context',
            'sku' => 'SKU-REDIRECT-CONTEXT-001',
            'description' => 'Edicion con contexto',
            'category_id' => $category->id,
            'price' => 22345,
            'stock' => 11,
            'is_active' => 1,
        ];

        $indexContext = [
            'q' => 'guante',
            'status' => 'inactive',
            'media' => 'without_photo',
            'sort' => 'name_desc',
            'per_page' => 30,
            'page' => 2,
        ];

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->put('/admin/products/'.$product->id, array_merge($basePayload, [
                'after_save' => 'save',
                'index_context' => $indexContext,
                '_token' => 'test-token',
            ]))
            ->assertRedirect(route('admin.products.edit', array_merge(['product' => $product], $indexContext)));

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->put('/admin/products/'.$product->id, array_merge($basePayload, [
                'after_save' => 'stay',
                'index_context' => $indexContext,
                '_token' => 'test-token',
            ]))
            ->assertRedirect(route('admin.products.edit', array_merge(['product' => $product], $indexContext)));

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->put('/admin/products/'.$product->id, array_merge($basePayload, [
                'after_save' => 'index',
                'index_context' => $indexContext,
                '_token' => 'test-token',
            ]))
            ->assertRedirect(route('admin.products.index', $indexContext));
    }

    public function test_admin_can_deactivate_and_remove_product_media(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-MEDIA-001');

        $photo = $product->photos()->create([
            'path' => 'products/photos/test-remove.png',
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        $document = $product->documents()->create([
            'type' => 'tech_sheet',
            'path' => 'products/documents/test-remove.pdf',
            'filename' => 'Ficha-remove.pdf',
        ]);

        $video = $product->videos()->create([
            'url' => 'https://www.youtube.com/watch?v=test-remove',
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->patch('/admin/products/'.$product->id.'/status', ['is_active' => 0, '_token' => 'test-token'])
            ->assertRedirect();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'is_active' => false,
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->delete('/admin/products/'.$product->id.'/photos/'.$photo->id, ['_token' => 'test-token'])
            ->assertRedirect();

        $this->assertDatabaseMissing('product_photos', ['id' => $photo->id]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->delete('/admin/products/'.$product->id.'/documents/'.$document->id, ['_token' => 'test-token'])
            ->assertRedirect();

        $this->assertDatabaseMissing('product_documents', ['id' => $document->id]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->delete('/admin/products/'.$product->id.'/videos/'.$video->id, ['_token' => 'test-token'])
            ->assertRedirect();

        $this->assertDatabaseMissing('product_videos', ['id' => $video->id]);
    }

    public function test_admin_can_update_simple_product_stock_from_index(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-STOCK-LIST-001');

        $indexContext = [
            'q' => 'SKU-STOCK-LIST-001',
            'status' => 'active',
            'sort' => 'stock_desc',
            'per_page' => 30,
            'page' => 2,
        ];

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->patch('/admin/products/'.$product->id.'/stock', [
                'stock' => 48.5,
                'index_context' => $indexContext,
                '_token' => 'test-token',
            ])
            ->assertRedirect(route('admin.products.index', $indexContext))
            ->assertSessionHas('status', 'Stock actualizado.');

        $product->refresh();
        $this->assertSame(48.5, (float) $product->stock);
    }

    public function test_admin_cannot_update_parent_stock_when_product_has_active_variants(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProductWithVariants($category, 'SKU-STOCK-VARIANT-BLOCK-001', [7.0, 5.0]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->patch('/admin/products/'.$product->id.'/stock', [
                'stock' => 90,
                '_token' => 'test-token',
            ])
            ->assertRedirect('/admin/products')
            ->assertSessionHas('error', 'Este producto usa variantes activas. Actualiza el stock por variante.');

        $product->refresh();
        $this->assertSame(12.0, (float) $product->stock);
    }

    public function test_admin_can_update_variant_stocks_from_index_and_recalculate_total(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProductWithVariants($category, 'SKU-STOCK-VARIANT-001', [4.0, 8.0]);
        $variants = $product->variants()->orderBy('id')->get()->values();

        $indexContext = [
            'q' => 'SKU-STOCK-VARIANT-001',
            'status' => 'active',
            'sort' => 'name_asc',
            'per_page' => 15,
            'page' => 1,
        ];

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->patch('/admin/products/'.$product->id.'/variants/stock', [
                'variants' => [
                    ['id' => $variants[0]->id, 'stock' => 3.5],
                    ['id' => $variants[1]->id, 'stock' => 11],
                ],
                'index_context' => $indexContext,
                '_token' => 'test-token',
            ])
            ->assertRedirect(route('admin.products.index', $indexContext))
            ->assertSessionHas('status', 'Stock por variantes actualizado.');

        $this->assertSame(3.5, (float) $variants[0]->fresh()->stock);
        $this->assertSame(11.0, (float) $variants[1]->fresh()->stock);

        $product->refresh();
        $this->assertSame(14.5, (float) $product->stock);
    }

    public function test_admin_variant_stock_update_rejects_foreign_variant_ids(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $targetProduct = $this->createProductWithVariants($category, 'SKU-STOCK-TARGET-001', [2.0, 6.0]);
        $otherProduct = $this->createProductWithVariants($category, 'SKU-STOCK-OTHER-001', [5.0, 9.0]);

        $targetVariant = $targetProduct->variants()->orderBy('id')->firstOrFail();
        $foreignVariant = $otherProduct->variants()->orderBy('id')->firstOrFail();

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->from('/admin/products')
            ->patch('/admin/products/'.$targetProduct->id.'/variants/stock', [
                'variants' => [
                    ['id' => $targetVariant->id, 'stock' => 10],
                    ['id' => $foreignVariant->id, 'stock' => 1],
                ],
                '_token' => 'test-token',
            ])
            ->assertRedirect('/admin/products')
            ->assertSessionHasErrors(['variants.1.id']);

        $targetProduct->refresh();
        $this->assertSame(8.0, (float) $targetProduct->stock);
        $this->assertSame(2.0, (float) $targetVariant->fresh()->stock);
    }

    public function test_admin_can_delete_product_from_admin_route(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-DELETE-001');

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->delete('/admin/products/'.$product->id, ['_token' => 'test-token'])
            ->assertRedirect('/admin/products')
            ->assertSessionHas('status', 'Producto eliminado.');

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    public function test_admin_can_delete_product_and_preserve_listing_context(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-DELETE-CONTEXT-001');

        $product->update(['is_active' => false]);
        $product->photos()->create([
            'path' => 'products/photos/delete-context.png',
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        $indexContext = [
            'q' => 'SKU-DELETE-CONTEXT-001',
            'status' => 'inactive',
            'media' => 'with_photo',
            'sort' => 'name_desc',
            'per_page' => 30,
        ];

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->delete('/admin/products/'.$product->id, [
                'index_context' => $indexContext,
                '_token' => 'test-token',
            ])
            ->assertRedirect(route('admin.products.index', $indexContext))
            ->assertSessionHas('status', 'Producto eliminado.');

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    public function test_admin_delete_reduces_to_previous_page_when_filtered_page_becomes_invalid(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $token = 'PAGE-ADJUST-CONTEXT';

        for ($index = 1; $index <= 30; $index++) {
            Product::create([
                'name' => 'Producto '.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'sku' => 'SKU-PAGE-ADJUST-'.$index,
                'description' => $token,
                'category_id' => $category->id,
                'price' => 1000 + $index,
                'stock' => 10,
                'is_active' => true,
            ]);
        }

        $product = Product::create([
            'name' => 'Producto 31',
            'sku' => 'SKU-PAGE-ADJUST-31',
            'description' => $token,
            'category_id' => $category->id,
            'price' => 1031,
            'stock' => 10,
            'is_active' => true,
        ]);

        $indexContext = [
            'q' => $token,
            'status' => 'active',
            'sort' => 'name_asc',
            'per_page' => 30,
            'page' => 2,
        ];

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->delete('/admin/products/'.$product->id, [
                'index_context' => $indexContext,
                '_token' => 'test-token',
            ])
            ->assertRedirect(route('admin.products.index', [
                'q' => $token,
                'status' => 'active',
                'sort' => 'name_asc',
                'per_page' => 30,
            ]))
            ->assertSessionHas('status', 'Producto eliminado.');

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    public function test_guest_cannot_delete_product_from_admin_route(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-DELETE-GUEST-001');

        $this->delete('/admin/products/'.$product->id)
            ->assertRedirect('/login');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
        ]);
    }

    public function test_distributor_cannot_delete_product_from_admin_route(): void
    {
        $distributorUser = User::factory()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-DELETE-DIST-001');

        $this->actingAs($distributorUser)
            ->delete('/admin/products/'.$product->id)
            ->assertForbidden();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
        ]);
    }

    public function test_admin_can_duplicate_simple_product_as_inactive_copy_with_unique_sku(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = Product::create([
            'name' => 'Producto Duplicable',
            'brand' => 'Marca Dup',
            'sku' => 'SKU-DUPLICATE-BASE',
            'description' => 'Producto base para duplicar',
            'category_id' => $category->id,
            'price' => 31500,
            'stock' => 18,
            'is_active' => true,
            'is_vat_excluded' => true,
        ]);
        Product::create([
            'name' => 'Producto Copia Existente',
            'sku' => 'SKU-DUPLICATE-BASE-COPIA',
            'description' => 'Producto existente para forzar SKU incremental',
            'category_id' => $category->id,
            'price' => 10000,
            'stock' => 1,
            'is_active' => false,
        ]);

        $indexContext = [
            'q' => 'duplicable',
            'status' => 'active',
            'sort' => 'name_asc',
            'per_page' => 30,
            'page' => 2,
        ];

        $response = $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->post('/admin/products/'.$product->id.'/duplicate', [
                'index_context' => $indexContext,
                '_token' => 'test-token',
            ]);

        $duplicate = Product::query()->where('sku', 'SKU-DUPLICATE-BASE-COPIA-2')->firstOrFail();

        $response
            ->assertRedirect(route('admin.products.edit', array_merge(['product' => $duplicate], $indexContext)))
            ->assertSessionHas('status', 'Producto duplicado como copia inactiva.');

        $this->assertNotSame($product->id, $duplicate->id);
        $this->assertSame('Producto Duplicable (Copia)', $duplicate->name);
        $this->assertSame('Marca Dup', $duplicate->brand);
        $this->assertSame('Producto base para duplicar', $duplicate->description);
        $this->assertSame($category->id, $duplicate->category_id);
        $this->assertSame(31500.0, (float) $duplicate->price);
        $this->assertSame(18.0, (float) $duplicate->stock);
        $this->assertFalse((bool) $duplicate->is_active);
        $this->assertTrue((bool) $duplicate->is_vat_excluded);
    }

    public function test_admin_can_duplicate_product_variants_for_the_new_product(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProductWithVariants($category, 'SKU-VARIANT-DUP-001', [4.0, 8.0]);
        $originalVariants = $product->variants()->orderBy('sort_order')->get()->values();

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->post('/admin/products/'.$product->id.'/duplicate', ['_token' => 'test-token'])
            ->assertRedirect();

        $duplicate = Product::query()->where('sku', 'SKU-VARIANT-DUP-001-COPIA')->firstOrFail();
        $duplicatedVariants = $duplicate->variants()->orderBy('sort_order')->get()->values();

        $this->assertSame($product->variant_attribute_id, $duplicate->variant_attribute_id);
        $this->assertFalse((bool) $duplicate->is_active);
        $this->assertCount($originalVariants->count(), $duplicatedVariants);

        foreach ($originalVariants as $index => $originalVariant) {
            $duplicatedVariant = $duplicatedVariants[$index];

            $this->assertSame($duplicate->id, $duplicatedVariant->product_id);
            $this->assertSame($originalVariant->product_attribute_value_id, $duplicatedVariant->product_attribute_value_id);
            $this->assertSame((float) $originalVariant->price, (float) $duplicatedVariant->price);
            $this->assertSame((float) $originalVariant->stock, (float) $duplicatedVariant->stock);
            $this->assertSame((bool) $originalVariant->is_active, (bool) $duplicatedVariant->is_active);
            $this->assertSame((int) $originalVariant->sort_order, (int) $duplicatedVariant->sort_order);
        }
    }

    public function test_admin_can_duplicate_product_media_to_independent_files(): void
    {
        Storage::fake('public');
        Storage::fake('private');

        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-MEDIA-DUP-001');

        Storage::disk('public')->put('products/photos/original-photo.jpg', 'photo-bytes');
        Storage::disk('private')->put('products/documents/original-tech.pdf', '%PDF-tech');
        Storage::disk('public')->put('products/documents/legacy-invima.pdf', '%PDF-legacy');

        $product->photos()->create([
            'path' => 'products/photos/original-photo.jpg',
            'photo_width' => 640,
            'photo_height' => 480,
            'is_primary' => true,
            'sort_order' => 1,
        ]);
        $product->documents()->create([
            'type' => 'tech_sheet',
            'path' => 'products/documents/original-tech.pdf',
            'filename' => 'original-tech.pdf',
            'sort_order' => 1,
        ]);
        $product->documents()->create([
            'type' => 'invima',
            'path' => 'products/documents/legacy-invima.pdf',
            'filename' => 'legacy-invima.pdf',
            'sort_order' => 2,
        ]);
        $product->videos()->create([
            'url' => 'https://example.com/product-video',
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->post('/admin/products/'.$product->id.'/duplicate', ['_token' => 'test-token'])
            ->assertRedirect();

        $duplicate = Product::query()->where('sku', 'SKU-MEDIA-DUP-001-COPIA')->firstOrFail();
        $duplicatedPhoto = $duplicate->photos()->firstOrFail();
        $duplicatedDocuments = $duplicate->documents()->orderBy('sort_order')->get()->values();
        $duplicatedVideo = $duplicate->videos()->firstOrFail();

        $this->assertNotSame('products/photos/original-photo.jpg', $duplicatedPhoto->path);
        $this->assertSame(640, (int) $duplicatedPhoto->photo_width);
        $this->assertSame(480, (int) $duplicatedPhoto->photo_height);
        $this->assertTrue((bool) $duplicatedPhoto->is_primary);
        Storage::disk('public')->assertExists($duplicatedPhoto->path);
        $this->assertSame('photo-bytes', Storage::disk('public')->get($duplicatedPhoto->path));

        $this->assertCount(2, $duplicatedDocuments);
        $this->assertSame(['tech_sheet', 'invima'], $duplicatedDocuments->pluck('type')->all());
        $this->assertSame(['original-tech.pdf', 'legacy-invima.pdf'], $duplicatedDocuments->pluck('filename')->all());
        $this->assertNotContains('products/documents/original-tech.pdf', $duplicatedDocuments->pluck('path')->all());
        $this->assertNotContains('products/documents/legacy-invima.pdf', $duplicatedDocuments->pluck('path')->all());
        Storage::disk('private')->assertExists($duplicatedDocuments[0]->path);
        Storage::disk('private')->assertExists($duplicatedDocuments[1]->path);
        $this->assertSame('%PDF-tech', Storage::disk('private')->get($duplicatedDocuments[0]->path));
        $this->assertSame('%PDF-legacy', Storage::disk('private')->get($duplicatedDocuments[1]->path));
        Storage::disk('public')->assertExists('products/documents/legacy-invima.pdf');

        $this->assertSame('https://example.com/product-video', $duplicatedVideo->url);
        $this->assertSame(1, (int) $duplicatedVideo->sort_order);
    }

    public function test_duplicate_product_does_not_copy_orders_or_document_download_history(): void
    {
        Storage::fake('private');

        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-HISTORY-DUP-001');

        Storage::disk('private')->put('products/documents/history-tech.pdf', '%PDF-history');
        $document = $product->documents()->create([
            'type' => 'tech_sheet',
            'path' => 'products/documents/history-tech.pdf',
            'filename' => 'history-tech.pdf',
            'sort_order' => 1,
        ]);

        $distributor = Distributor::factory()->create();
        DocumentDownload::create([
            'distributor_id' => $distributor->id,
            'product_document_id' => $document->id,
            'downloaded_at' => now(),
        ]);
        OrderItem::factory()->create([
            'product_id' => $product->id,
            'product_name_snapshot' => $product->name,
            'sku_snapshot' => $product->sku,
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->post('/admin/products/'.$product->id.'/duplicate', ['_token' => 'test-token'])
            ->assertRedirect();

        $duplicate = Product::query()->where('sku', 'SKU-HISTORY-DUP-001-COPIA')->firstOrFail();
        $duplicatedDocument = $duplicate->documents()->firstOrFail();

        $this->assertSame(1, $product->orderItems()->count());
        $this->assertSame(1, $document->downloads()->count());
        $this->assertSame(0, $duplicate->orderItems()->count());
        $this->assertSame(0, $duplicatedDocument->downloads()->count());
    }

    public function test_admin_can_duplicate_product_when_document_record_has_no_file(): void
    {
        Storage::fake('private');

        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-DUPLICATE-NO-DOCUMENT-FILE-001');

        $product->documents()->create([
            'type' => 'tech_sheet',
            'path' => 'products/documents/missing-tech-sheet.pdf',
            'filename' => 'missing-tech-sheet.pdf',
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->post('/admin/products/'.$product->id.'/duplicate', ['_token' => 'test-token'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Producto duplicado como copia inactiva.');

        $duplicate = Product::query()->where('sku', 'SKU-DUPLICATE-NO-DOCUMENT-FILE-001-COPIA')->firstOrFail();

        $this->assertFalse((bool) $duplicate->is_active);
        $this->assertSame(0, $duplicate->documents()->count());
    }

    public function test_admin_can_duplicate_product_when_photo_record_has_no_file(): void
    {
        Storage::fake('public');

        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-DUPLICATE-MISSING-FILE-001');

        Storage::disk('public')->put('products/photos/existing-photo.jpg', 'existing-photo');
        $product->photos()->create([
            'path' => 'products/photos/existing-photo.jpg',
            'is_primary' => true,
            'sort_order' => 1,
        ]);
        $product->photos()->create([
            'path' => 'products/photos/missing-photo.jpg',
            'is_primary' => false,
            'sort_order' => 2,
        ]);

        $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->post('/admin/products/'.$product->id.'/duplicate', ['_token' => 'test-token'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Producto duplicado como copia inactiva.');

        $duplicate = Product::query()->where('sku', 'SKU-DUPLICATE-MISSING-FILE-001-COPIA')->firstOrFail();
        $duplicatedPhoto = $duplicate->photos()->firstOrFail();

        $this->assertSame(1, $duplicate->photos()->count());
        $this->assertNotSame('products/photos/existing-photo.jpg', $duplicatedPhoto->path);
        Storage::disk('public')->assertExists($duplicatedPhoto->path);
        $this->assertSame('existing-photo', Storage::disk('public')->get($duplicatedPhoto->path));
    }

    public function test_guest_and_distributor_cannot_duplicate_product_from_admin_route(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-DUPLICATE-AUTH-001');

        $this->post('/admin/products/'.$product->id.'/duplicate')
            ->assertRedirect('/login');

        $this->actingAs(User::factory()->create())
            ->post('/admin/products/'.$product->id.'/duplicate')
            ->assertForbidden();

        $this->assertDatabaseMissing('products', [
            'sku' => 'SKU-DUPLICATE-AUTH-001-COPIA',
        ]);
    }

    public function test_admin_can_store_product_with_manual_document(): void
    {
        Storage::fake('private');

        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $response = $this->actingAs($admin)
            ->post('/admin/products', array_merge($this->validProductPayload($category), [
                'manual' => $this->fakePdfUpload('manual-usuario.pdf'),
            ]));

        $product = Product::query()->where('sku', 'SKU-NEW-001')->firstOrFail();
        $document = $product->documents()->where('type', 'manual')->first();

        $response->assertRedirect('/admin/products/'.$product->id.'/edit');
        $this->assertNotNull($document);
        Storage::disk('private')->assertExists($document->path);
    }

    public function test_admin_can_store_product_with_invima_quick_guide_and_calibration_documents(): void
    {
        Storage::fake('private');

        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $response = $this->actingAs($admin)
            ->post('/admin/products', array_merge($this->validProductPayload($category), [
                'invima' => $this->fakePdfUpload('invima.pdf'),
                'quick_guide' => $this->fakePdfUpload('guia-rapida.pdf'),
                'calibration_document' => $this->fakePdfUpload('calibracion.pdf'),
            ]));

        $product = Product::query()->where('sku', 'SKU-NEW-001')->firstOrFail();
        $invima = $product->documents()->where('type', 'invima')->first();
        $quickGuide = $product->documents()->where('type', 'quick_guide')->first();
        $calibrationDocument = $product->documents()->where('type', 'calibration_document')->first();

        $response->assertRedirect('/admin/products/'.$product->id.'/edit');
        $this->assertNotNull($invima);
        $this->assertNotNull($quickGuide);
        $this->assertNotNull($calibrationDocument);
        Storage::disk('private')->assertExists($invima->path);
        Storage::disk('private')->assertExists($quickGuide->path);
        Storage::disk('private')->assertExists($calibrationDocument->path);
    }

    public function test_admin_can_mark_product_as_vat_excluded(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $payload = array_merge($this->validProductPayload($category), [
            'sku' => 'SKU-VAT-EXCLUDED-001',
            'is_vat_excluded' => 1,
        ]);

        $response = $this->actingAs($admin)->post('/admin/products', $payload);

        $product = Product::query()->where('sku', 'SKU-VAT-EXCLUDED-001')->firstOrFail();

        $response->assertRedirect('/admin/products/'.$product->id.'/edit');
        $this->assertTrue((bool) $product->is_vat_excluded);

        $this->actingAs($admin)
            ->get('/admin/products/'.$product->id.'/edit')
            ->assertOk()
            ->assertSee('Producto excluido de IVA');
        $this->get('/admin/products')->assertOk()->assertSee('· Excluido de IVA');
    }

    public function test_admin_update_replaces_existing_manual_document(): void
    {
        Storage::fake('private');

        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-MANUAL-UPDATE-001');

        Storage::disk('private')->put('products/documents/manual-anterior.pdf', '%PDF-1.4 old manual');
        $existingDocument = $product->documents()->create([
            'type' => 'manual',
            'path' => 'products/documents/manual-anterior.pdf',
            'filename' => 'manual-anterior.pdf',
        ]);

        $payload = [
            'name' => 'Producto Editor',
            'brand' => 'Marca Manual',
            'sku' => 'SKU-MANUAL-UPDATE-001',
            'description' => 'Producto con manual actualizado',
            'category_id' => $category->id,
            'price' => 10000,
            'stock' => 15,
            'is_active' => 1,
            'manual' => $this->fakePdfUpload('manual-nuevo.pdf'),
        ];

        $response = $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->put('/admin/products/'.$product->id, array_merge($payload, ['_token' => 'test-token']));

        $updatedDocument = $product->fresh()->documents()->where('type', 'manual')->first();

        $response->assertRedirect('/admin/products/'.$product->id.'/edit');
        $this->assertNotNull($updatedDocument);
        $this->assertSame($existingDocument->id, $updatedDocument->id);
        $this->assertNotSame($existingDocument->path, $updatedDocument->path);
        Storage::disk('private')->assertMissing($existingDocument->path);
        Storage::disk('private')->assertExists($updatedDocument->path);
        $this->assertSame(1, $product->fresh()->documents()->where('type', 'manual')->count());
    }

    public function test_admin_update_replaces_existing_invima_quick_guide_and_calibration_documents(): void
    {
        Storage::fake('private');

        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProduct($category, 'SKU-REGULATORY-UPDATE-001');

        Storage::disk('private')->put('products/documents/invima-anterior.pdf', '%PDF-1.4 old invima');
        Storage::disk('private')->put('products/documents/guia-anterior.pdf', '%PDF-1.4 old guide');
        Storage::disk('private')->put('products/documents/calibracion-anterior.pdf', '%PDF-1.4 old calibration');
        $existingInvima = $product->documents()->create([
            'type' => 'invima',
            'path' => 'products/documents/invima-anterior.pdf',
            'filename' => 'invima-anterior.pdf',
        ]);
        $existingQuickGuide = $product->documents()->create([
            'type' => 'quick_guide',
            'path' => 'products/documents/guia-anterior.pdf',
            'filename' => 'guia-anterior.pdf',
        ]);
        $existingCalibrationDocument = $product->documents()->create([
            'type' => 'calibration_document',
            'path' => 'products/documents/calibracion-anterior.pdf',
            'filename' => 'calibracion-anterior.pdf',
        ]);

        $payload = [
            'name' => 'Producto Editor',
            'brand' => 'Marca Regulatoria',
            'sku' => 'SKU-REGULATORY-UPDATE-001',
            'description' => 'Producto con documentos regulatorios actualizados',
            'category_id' => $category->id,
            'price' => 10000,
            'stock' => 15,
            'is_active' => 1,
            'invima' => $this->fakePdfUpload('invima-nuevo.pdf'),
            'quick_guide' => $this->fakePdfUpload('guia-nueva.pdf'),
            'calibration_document' => $this->fakePdfUpload('calibracion-nueva.pdf'),
        ];

        $response = $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->put('/admin/products/'.$product->id, array_merge($payload, ['_token' => 'test-token']));

        $updatedInvima = $product->fresh()->documents()->where('type', 'invima')->first();
        $updatedQuickGuide = $product->fresh()->documents()->where('type', 'quick_guide')->first();
        $updatedCalibrationDocument = $product->fresh()->documents()->where('type', 'calibration_document')->first();

        $response->assertRedirect('/admin/products/'.$product->id.'/edit');
        $this->assertNotNull($updatedInvima);
        $this->assertNotNull($updatedQuickGuide);
        $this->assertNotNull($updatedCalibrationDocument);
        $this->assertSame($existingInvima->id, $updatedInvima->id);
        $this->assertSame($existingQuickGuide->id, $updatedQuickGuide->id);
        $this->assertSame($existingCalibrationDocument->id, $updatedCalibrationDocument->id);
        $this->assertNotSame($existingInvima->path, $updatedInvima->path);
        $this->assertNotSame($existingQuickGuide->path, $updatedQuickGuide->path);
        $this->assertNotSame($existingCalibrationDocument->path, $updatedCalibrationDocument->path);
        Storage::disk('private')->assertMissing($existingInvima->path);
        Storage::disk('private')->assertMissing($existingQuickGuide->path);
        Storage::disk('private')->assertMissing($existingCalibrationDocument->path);
        Storage::disk('private')->assertExists($updatedInvima->path);
        Storage::disk('private')->assertExists($updatedQuickGuide->path);
        Storage::disk('private')->assertExists($updatedCalibrationDocument->path);
        $this->assertSame(1, $product->fresh()->documents()->where('type', 'invima')->count());
        $this->assertSame(1, $product->fresh()->documents()->where('type', 'quick_guide')->count());
        $this->assertSame(1, $product->fresh()->documents()->where('type', 'calibration_document')->count());
    }

    public function test_new_active_product_requires_manual_silver_price(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $payload = $this->validProductPayload($category);
        unset($payload['silver_price']);

        $this->actingAs($admin)
            ->post('/admin/products', $payload)
            ->assertRedirect()
            ->assertSessionHasErrors('silver_price');

        $this->assertDatabaseMissing('products', ['sku' => $payload['sku']]);
    }

    public function test_store_product_shows_clear_error_when_tech_sheet_exceeds_individual_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $response = $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', array_merge($this->validProductPayload($category), [
                'tech_sheet' => UploadedFile::fake()->create('ficha-tecnica.pdf', ProductUploadLimits::techSheetMaxSizeKb() + 1, 'application/pdf'),
            ]));

        $response
            ->assertRedirect('/admin/products/create')
            ->assertSessionHasErrors([
                'tech_sheet' => 'La ficha tecnica debe pesar como maximo '.ProductUploadLimits::techSheetMaxSizeLabel().'.',
            ]);
    }

    public function test_store_product_shows_clear_error_when_manual_exceeds_individual_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $response = $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', array_merge($this->validProductPayload($category), [
                'manual' => UploadedFile::fake()->create('manual-usuario.pdf', ProductUploadLimits::manualMaxSizeKb() + 1, 'application/pdf'),
            ]));

        $response
            ->assertRedirect('/admin/products/create')
            ->assertSessionHasErrors([
                'manual' => 'El manual de usuario debe pesar como maximo '.ProductUploadLimits::manualMaxSizeLabel().'.',
            ]);
    }

    public function test_store_product_shows_clear_error_when_invima_quick_guide_and_calibration_exceed_individual_limits(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $response = $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', array_merge($this->validProductPayload($category), [
                'invima' => UploadedFile::fake()->create('invima.pdf', ProductUploadLimits::invimaMaxSizeKb() + 1, 'application/pdf'),
                'quick_guide' => UploadedFile::fake()->create('guia-rapida.pdf', ProductUploadLimits::quickGuideMaxSizeKb() + 1, 'application/pdf'),
                'calibration_document' => UploadedFile::fake()->create('calibracion.pdf', ProductUploadLimits::calibrationDocumentMaxSizeKb() + 1, 'application/pdf'),
            ]));

        $response
            ->assertRedirect('/admin/products/create')
            ->assertSessionHasErrors([
                'invima' => 'El INVIMA debe pesar como maximo '.ProductUploadLimits::invimaMaxSizeLabel().'.',
                'quick_guide' => 'La guia rapida del producto debe pesar como maximo '.ProductUploadLimits::quickGuideMaxSizeLabel().'.',
                'calibration_document' => 'El documento de calibracion debe pesar como maximo '.ProductUploadLimits::calibrationDocumentMaxSizeLabel().'.',
            ]);
    }

    public function test_store_product_shows_clear_error_when_photo_exceeds_individual_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $response = $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', array_merge($this->validProductPayload($category), [
                'photos' => [
                    UploadedFile::fake()->create('producto-grande.jpg', ProductUploadLimits::photoMaxSizeKb() + 1, 'image/jpeg'),
                ],
            ]));

        $response
            ->assertRedirect('/admin/products/create')
            ->assertSessionHasErrors([
                'photos.0' => 'Cada foto debe pesar como maximo '.ProductUploadLimits::photoMaxSizeLabel().'.',
            ]);
    }

    public function test_post_too_large_redirects_back_with_media_upload_error(): void
    {
        $admin = User::factory()->admin()->create();

        Route::middleware('web')->post('/test-post-too-large', function () {
            throw new PostTooLargeException;
        });

        $response = $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/test-post-too-large');

        $response
            ->assertRedirect('/admin/products/create')
            ->assertSessionHasErrors([
                'media_upload' => ProductUploadLimits::totalSizeExceededMessage(),
            ]);
    }

    public function test_store_product_shows_clear_error_when_photo_upload_is_rejected_by_php_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $response = $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', array_merge($this->validProductPayload($category), [
                'photos' => [
                    $this->invalidUploadedFile('producto-servidor.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE),
                ],
            ]));

        $response
            ->assertRedirect('/admin/products/create')
            ->assertSessionHasErrors([
                'photos.0' => ProductUploadLimits::photoUploadFailedMessage(),
            ]);
    }

    public function test_store_product_requires_stock_when_product_is_published(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $payload = $this->validProductPayload($category);
        unset($payload['stock']);
        $payload['sku'] = 'SKU-NEW-NO-STOCK-001';
        $payload['is_active'] = 1;

        $response = $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', $payload);

        $response
            ->assertRedirect('/admin/products/create')
            ->assertSessionHasErrors([
                'stock' => 'El stock es obligatorio para publicar el producto.',
            ]);
    }

    public function test_store_product_requires_variant_stock_when_product_with_variants_is_published(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        $response = $this->actingAs($admin)
            ->from('/admin/products/create')
            ->post('/admin/products', [
                'name' => 'Producto Variante sin Stock',
                'brand' => 'Marca Variante',
                'sku' => 'SKU-VAR-NO-STOCK-001',
                'description' => 'Producto con variante sin stock',
                'category_id' => $category->id,
                'has_variants' => 1,
                'new_variant_attribute_name' => 'Color',
                'variants' => [
                    ['value' => 'Rojo', 'price' => 18000, 'stock' => 5],
                    ['value' => 'Azul', 'price' => 21000, 'stock' => ''],
                ],
                'is_active' => 1,
            ]);

        $response
            ->assertRedirect('/admin/products/create')
            ->assertSessionHasErrors([
                'variants.1.stock' => 'El stock de cada variante es obligatorio para publicar el producto.',
            ]);
    }

    public function test_admin_can_convert_variant_product_to_simple_when_empty_variant_row_is_submitted(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();
        $product = $this->createProductWithVariants($category, 'SKU-CONVERT-SIMPLE-001', [6.0]);

        $response = $this->actingAs($admin)
            ->withSession(['_token' => 'test-token'])
            ->from('/admin/products/'.$product->id.'/edit')
            ->put('/admin/products/'.$product->id, [
                'name' => 'Producto Simple Convertido',
                'brand' => 'Marca Simple',
                'sku' => 'SKU-CONVERT-SIMPLE-001',
                'description' => 'Producto convertido a simple',
                'category_id' => $category->id,
                'has_variants' => 0,
                'variant_attribute_id' => $product->variant_attribute_id,
                'variants' => [
                    ['value' => null, 'price' => null, 'stock' => null],
                ],
                'price' => 22000,
                'stock' => 9,
                'is_active' => 1,
                '_token' => 'test-token',
            ]);

        $response
            ->assertRedirect('/admin/products/'.$product->id.'/edit')
            ->assertSessionHasNoErrors();

        $product->refresh();

        $this->assertNull($product->variant_attribute_id);
        $this->assertSame(0, $product->variants()->count());
        $this->assertSame(22000.0, (float) $product->price);
        $this->assertSame(9.0, (float) $product->stock);
    }

    public function test_post_too_large_without_referer_uses_safe_fallback_and_preserves_old_input(): void
    {
        $admin = User::factory()->admin()->create();
        $category = $this->createCategory();

        Route::middleware('web')->post('/test-post-too-large-fallback', function () {
            throw new PostTooLargeException;
        });

        $payload = array_merge($this->validProductPayload($category), [
            'description' => 'Producto que debe volver al formulario con datos previos.',
        ]);

        $response = $this->actingAs($admin)
            ->post('/test-post-too-large-fallback', $payload);

        $response
            ->assertRedirect(route('admin.products.create'))
            ->assertSessionHasErrors([
                'media_upload' => ProductUploadLimits::totalSizeExceededMessage(),
            ])
            ->assertSessionHasInput([
                'name' => $payload['name'],
                'brand' => $payload['brand'],
                'sku' => $payload['sku'],
            ]);
    }

    private function createProductWithVariants(Category $category, string $sku, array $stocks): Product
    {
        $attribute = ProductAttribute::create([
            'name' => 'Color '.$sku,
            'slug' => strtolower(str_replace('_', '-', $sku)).'-color',
        ]);

        $product = Product::create([
            'name' => 'Producto Variante '.$sku,
            'sku' => $sku,
            'description' => 'Producto con variantes para pruebas de stock',
            'category_id' => $category->id,
            'variant_attribute_id' => $attribute->id,
            'price' => 10000,
            'stock' => array_sum($stocks),
            'is_active' => true,
        ]);

        foreach (array_values($stocks) as $index => $stock) {
            $valueLabel = 'Opcion '.($index + 1).' '.$sku;
            $value = ProductAttributeValue::create([
                'product_attribute_id' => $attribute->id,
                'value' => $valueLabel,
                'slug' => strtolower(str_replace(' ', '-', $valueLabel)),
            ]);

            $product->variants()->create([
                'product_attribute_value_id' => $value->id,
                'price' => 10000 + ($index * 1500),
                'stock' => $stock,
                'is_active' => true,
                'sort_order' => $index + 1,
            ]);
        }

        return $product->refresh();
    }

    private function createCategory(): Category
    {
        return Category::create([
            'parent_id' => null,
            'name' => 'Categoria Editor Product',
            'slug' => 'categoria-editor-product',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    private function createProduct(Category $category, string $sku): Product
    {
        return Product::create([
            'name' => 'Producto Editor',
            'sku' => $sku,
            'description' => 'Producto de prueba editor',
            'category_id' => $category->id,
            'price' => 10000,
            'stock' => 15,
            'is_active' => true,
        ]);
    }

    private function validProductPayload(Category $category): array
    {
        return [
            'name' => 'Producto Nuevo',
            'brand' => 'Marca Nueva',
            'sku' => 'SKU-NEW-001',
            'description' => 'Producto con media',
            'category_id' => $category->id,
            'price' => 15000,
            'silver_price' => 16000,
            'stock' => 12,
            'is_active' => 1,
        ];
    }

    private function invalidUploadedFile(string $filename, string $mimeType, int $error): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'product-upload-');

        if ($tempPath === false) {
            throw new \RuntimeException('No fue posible crear un archivo temporal para la prueba.');
        }

        file_put_contents($tempPath, 'temporary-upload');

        return new UploadedFile($tempPath, $filename, $mimeType, $error, true);
    }

    private function fakePdfUpload(string $filename): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'product-manual-upload-');

        if ($tempPath === false) {
            throw new \RuntimeException('No fue posible crear un PDF temporal para la prueba.');
        }

        file_put_contents($tempPath, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n");

        return new UploadedFile($tempPath, $filename, 'application/pdf', null, true);
    }
}
