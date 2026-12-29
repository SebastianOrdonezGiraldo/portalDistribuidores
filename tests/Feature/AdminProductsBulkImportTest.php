<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Categories\Models\Category;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminProductsBulkImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_admin_can_download_products_import_template(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->get('/admin/products/import/template');

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString(
            'sku;nombre;marca;descripcion;categoria;precio_oro;precio_plata;stock;activo;iva_excluido',
            $response->streamedContent(),
        );
    }

    public function test_admin_can_bulk_import_products_from_csv_with_upsert_logic(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::factory()->admin()->create();
        $category = Category::create([
            'parent_id' => null,
            'name' => 'Categoria Bulk Import',
            'slug' => 'categoria-bulk-import',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Product::create([
            'name' => 'Producto Existente',
            'brand' => 'Marca Original',
            'sku' => 'SKU-UPD-001',
            'description' => 'Original',
            'category_id' => $category->id,
            'price' => 10000,
            'stock' => 10,
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'action;sku;name;brand;description;category_id;price;stock;is_active',
            "upsert;SKU-UPD-001;Producto Actualizado;Marca A;Cambio por import;{$category->id};15000;22;1",
            "upsert;SKU-NEW-100;Producto Nuevo Bulk;Marca B;Alta por import;{$category->id};25000;7;0",
            "create;;Fila Invalida Sin SKU;Marca C;Error esperado;{$category->id};5000;1;1",
            "update;SKU-NO-EXISTE;Fila Invalida Update;Marca D;Error esperado;{$category->id};5000;1;1",
        ]);

        $file = UploadedFile::fake()->createWithContent('products-import.csv', $csvContent);

        $response = $this->import($admin, $file);

        $response->assertRedirect('/admin/products');
        $response->assertSessionHas('importReport', function (array $report): bool {
            return (int) ($report['total_rows'] ?? 0) === 4
                && (int) ($report['created'] ?? 0) === 1
                && (int) ($report['updated'] ?? 0) === 1
                && count($report['errors'] ?? []) === 2;
        });

        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-UPD-001',
            'name' => 'Producto Actualizado',
            'brand' => 'Marca A',
            'price' => 15000.00,
        ]);

        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-NEW-100',
            'name' => 'Producto Nuevo Bulk',
            'brand' => 'Marca B',
            'price' => 25000.00,
            'is_active' => false,
        ]);
    }

    public function test_bulk_import_preserves_stock_but_updates_price_for_externally_managed_stock_products(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::factory()->admin()->create();
        $category = Category::create([
            'parent_id' => null,
            'name' => 'Categoria Stock Externo Import',
            'slug' => 'categoria-stock-externo-import',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Product::create([
            'name' => 'Producto Existente',
            'brand' => 'Marca Original',
            'sku' => 'SKU-EXISTING',
            'description' => 'Original',
            'category_id' => $category->id,
            'price' => 10000,
            'stock' => 30,
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'action;sku;name;brand;description;category_id;price;stock;is_active',
            "upsert;SKU-EXISTING;Producto Actualizado;Marca Nueva;Catalogo actualizado;{$category->id};99999;1;1",
        ]);

        $file = UploadedFile::fake()->createWithContent('products-import-update.csv', $csvContent);

        $response = $this->import($admin, $file);

        $response->assertRedirect('/admin/products');

        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-EXISTING',
            'name' => 'Producto Actualizado',
            'brand' => 'Marca Nueva',
            'price' => 99999,
            'stock' => 1,
        ]);
    }

    public function test_bulk_import_without_silver_column_keeps_existing_silver_price(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::factory()->admin()->create();
        $category = Category::create([
            'parent_id' => null,
            'name' => 'Categoria Plata Legacy',
            'slug' => 'categoria-plata-legacy',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Product::create([
            'name' => 'Producto Con Plata Manual',
            'sku' => 'SKU-SILVER-KEEP',
            'category_id' => $category->id,
            'price' => 10000,
            'silver_price' => 12345,
            'stock' => 10,
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'action;sku;name;brand;description;category_id;price;stock;is_active',
            "update;SKU-SILVER-KEEP;Producto Con Plata Manual;Marca;Desc;{$category->id};11000;10;1",
            "upsert;SKU-SILVER-NEW;Producto Nuevo Legacy;Marca;Desc;{$category->id};20000;5;1",
        ]);

        $file = UploadedFile::fake()->createWithContent('products-import-legacy.csv', $csvContent);

        $this->import($admin, $file)
            ->assertRedirect('/admin/products');

        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-SILVER-KEEP',
            'price' => 11000,
            'silver_price' => 12345,
        ]);
        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-SILVER-NEW',
            'price' => 20000,
            'silver_price' => 20000,
        ]);
    }

    public function test_bulk_import_with_silver_column_updates_silver_price(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::factory()->admin()->create();
        $category = Category::create([
            'parent_id' => null,
            'name' => 'Categoria Plata Import',
            'slug' => 'categoria-plata-import',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Product::create([
            'name' => 'Producto Plata Actualizable',
            'sku' => 'SKU-SILVER-UPD',
            'category_id' => $category->id,
            'price' => 10000,
            'silver_price' => 12345,
            'stock' => 10,
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'action;sku;name;brand;description;category_id;price;silver_price;stock;is_active',
            "update;SKU-SILVER-UPD;Producto Plata Actualizable;Marca;Desc;{$category->id};11000;13500;10;1",
        ]);

        $file = UploadedFile::fake()->createWithContent('products-import-silver.csv', $csvContent);

        $this->import($admin, $file)
            ->assertRedirect('/admin/products');

        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-SILVER-UPD',
            'price' => 11000,
            'silver_price' => 13500,
        ]);
    }

    public function test_admin_can_bulk_import_vat_excluded_products_from_csv(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::factory()->admin()->create();
        $category = Category::create([
            'parent_id' => null,
            'name' => 'Categoria IVA Excluido',
            'slug' => 'categoria-iva-excluido',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $csvContent = implode("\n", [
            'action;sku;name;brand;description;category_id;price;stock;is_active;is_vat_excluded',
            "upsert;SKU-IVA-EXC-001;Producto IVA Excluido;Marca IVA;Alta con IVA excluido;{$category->id};34000;5;1;si",
        ]);

        $file = UploadedFile::fake()->createWithContent('products-import-vat.csv', $csvContent);

        $response = $this->import($admin, $file);

        $response->assertRedirect('/admin/products');
        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-IVA-EXC-001',
            'price' => 34000.00,
            'is_vat_excluded' => true,
        ]);
    }

    public function test_admin_can_bulk_import_using_category_slug_or_name(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::factory()->admin()->create();
        $category = Category::create([
            'parent_id' => null,
            'name' => 'Categoria Slug Name',
            'slug' => 'categoria-slug-name',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $csvContent = implode("\n", [
            'action;sku;name;brand;description;category_id;price;stock;is_active',
            'upsert;SKU-SLUG-001;Producto por slug;Marca Slug;Import con slug;categoria-slug-name;15000;5;1',
            'upsert;SKU-NAME-001;Producto por nombre;Marca Name;Import con nombre;   categoria slug name   ;17000;8;1',
        ]);

        $file = UploadedFile::fake()->createWithContent('products-import-category-refs.csv', $csvContent);

        $response = $this->import($admin, $file);

        $response->assertRedirect('/admin/products');
        $response->assertSessionHas('importReport', function (array $report): bool {
            return (int) ($report['created'] ?? 0) === 2
                && (int) ($report['updated'] ?? 0) === 0
                && count($report['errors'] ?? []) === 0;
        });

        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-SLUG-001',
            'brand' => 'Marca Slug',
            'category_id' => $category->id,
        ]);

        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-NAME-001',
            'brand' => 'Marca Name',
            'category_id' => $category->id,
        ]);
    }

    public function test_bulk_import_returns_clear_message_when_category_is_missing(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $admin = User::factory()->admin()->create();
        $category = Category::create([
            'parent_id' => null,
            'name' => 'Categoria Missing Validation',
            'slug' => 'categoria-missing-validation',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $csvContent = implode("\n", [
            'action;sku;name;brand;description;category_id;price;stock;is_active',
            'upsert;SKU-MISS-CAT;Producto sin categoria;Marca X;Debe fallar;;15000;5;1',
            "upsert;SKU-VALID-CAT;Producto valido;Marca Y;Debe pasar;{$category->id};17000;8;1",
        ]);

        $file = UploadedFile::fake()->createWithContent('products-import-missing-category.csv', $csvContent);

        $response = $this->import($admin, $file);

        $response->assertRedirect('/admin/products');
        $response->assertSessionHas('importReport', function (array $report): bool {
            $errors = $report['errors'] ?? [];

            return count($errors) === 1
                && str_contains((string) ($errors[0]['message'] ?? ''), 'falta: Categoría');
        });
    }

    public function test_only_the_columns_in_the_file_change(): void
    {
        $product = Product::factory()->inactive()->create([
            'sku' => 'KEEP-1', 'brand' => 'Welch', 'description' => 'Original', 'stock' => 12,
            'is_vat_excluded' => true, 'price' => 10000, 'silver_price' => 12000,
        ]);

        $this->importRows("sku;precio_oro\nKEEP-1;11000");

        $product->refresh();
        $this->assertSame('11000.00', $product->price);
        $this->assertSame('12000.00', $product->silver_price);
        $this->assertSame(['Welch', 'Original', '12.00'], [$product->brand, $product->description, $product->stock]);
        $this->assertTrue($product->is_vat_excluded);
        $this->assertFalse($product->is_active);
    }

    public function test_an_empty_cell_does_not_erase_the_current_value(): void
    {
        $product = Product::factory()->create(['sku' => 'KEEP-2', 'brand' => 'Welch', 'price' => 10000, 'silver_price' => 12000]);

        $this->importRows("sku;marca;precio_oro;precio_plata\nKEEP-2;;;13000");

        $product->refresh();
        $this->assertSame(['Welch', '10000.00', '13000.00'], [$product->brand, $product->price, $product->silver_price]);
    }

    #[DataProvider('writtenPrices')]
    public function test_prices_are_read_as_people_write_them(string $written, string $expected): void
    {
        $product = Product::factory()->create(['sku' => 'NUM-1', 'price' => 1, 'silver_price' => 1]);

        $this->importRows("sku;precio_oro\nNUM-1;{$written}");

        $this->assertSame($expected, $product->refresh()->price);
    }

    /** @return array<string, array{string, string}> */
    public static function writtenPrices(): array
    {
        return [
            'plain' => ['45000', '45000.00'],
            'thousands with a dot' => ['45.000', '45000.00'],
            'millions' => ['1.250.000', '1250000.00'],
            'thousands and decimals' => ['45.000,50', '45000.50'],
            'english style' => ['45,000.50', '45000.50'],
            'currency sign' => ['$ 45.000', '45000.00'],
            'decimal comma' => ['45000,5', '45000.50'],
        ];
    }

    public function test_a_file_saved_by_excel_in_windows_encoding_keeps_its_accents(): void
    {
        $category = Category::factory()->create(['name' => 'Diagnóstico', 'slug' => 'diagnostico']);

        $this->importRows((string) mb_convert_encoding("sku;nombre;categoría;precio_oro\nANSI-1;Tensiómetro niño;Diagnóstico;45.000", 'Windows-1252', 'UTF-8'));

        $this->assertDatabaseHas('products', ['sku' => 'ANSI-1', 'name' => 'Tensiómetro niño', 'category_id' => $category->id]);
    }

    public function test_stock_managed_by_contapyme_is_not_touched_and_manual_stock_is_recorded(): void
    {
        $managed = Product::factory()->create(['sku' => 'ERP-1', 'stock' => 30, 'stock_sync_status' => 'synced', 'stock_synced_at' => now()]);
        $manual = Product::factory()->create(['sku' => 'MAN-1', 'stock' => 5]);

        $this->importRows("sku;stock\nERP-1;999\nMAN-1;8");

        $this->assertSame('30.00', $managed->refresh()->stock);
        $this->assertSame('8.00', $manual->refresh()->stock);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $manual->id, 'source' => 'admin_import', 'previous_stock' => 5, 'new_stock' => 8]);
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $managed->id]);
    }

    public function test_uploading_shows_the_changes_without_saving_them(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['sku' => 'REV-1', 'name' => 'Oxímetro', 'price' => 45000, 'silver_price' => 50000]);
        Product::factory()->create(['sku' => 'REV-2', 'price' => 100, 'silver_price' => 200]);

        $this->actingAs($admin)->followingRedirects()
            ->post('/admin/products/import', ['file' => $this->csv("sku;precio_oro\nREV-1;60000\nREV-2;100\nREV-3;5\nREV-1;1\n7,14905E+11;5\nREV-2;abc")])
            ->assertOk()
            ->assertSeeInOrder(['1 producto por actualizar', 'Oxímetro', '$45.000', '$60.000', 'El Precio Plata queda más bajo que el Oro.'])
            ->assertSee('1 sin cambios')
            ->assertSee('Es un producto nuevo y falta: Nombre.')
            ->assertSee('ya aparece en la fila 2')
            ->assertSee('Excel cambió este SKU');

        $this->assertSame('45000.00', $product->refresh()->price);
    }

    public function test_nothing_is_applied_when_a_product_changed_after_the_review(): void
    {
        $admin = User::factory()->admin()->create();
        $product = Product::factory()->create(['sku' => 'REV-9', 'price' => 45000, 'silver_price' => 50000]);
        $review = $this->actingAs($admin)->post('/admin/products/import', ['file' => $this->csv("sku;precio_oro\nREV-9;46000")])->headers->get('Location');
        $fingerprint = $this->get($review)->viewData('plan')['fingerprint'];
        $product->update(['price' => 48000]);

        $this->post($review, ['fingerprint' => $fingerprint])->assertRedirect($review)->assertSessionHas('warning');

        $this->assertSame('48000.00', $product->refresh()->price);
    }

    public function test_a_file_of_another_admin_cannot_be_opened(): void
    {
        $review = $this->actingAs(User::factory()->admin()->create())
            ->post('/admin/products/import', ['file' => $this->csv("sku;precio_oro\nX;1")])->headers->get('Location');

        $this->actingAs(User::factory()->admin()->create())->get($review)
            ->assertRedirect('/admin/products/import')->assertSessionHas('warning');
    }

    public function test_a_file_without_sku_heading_is_rejected(): void
    {
        $this->actingAs(User::factory()->admin()->create())->followingRedirects()
            ->post('/admin/products/import', ['file' => $this->csv("nombre;precio_oro\nAlgo;1")])
            ->assertSee('uno debe ser SKU');
    }

    public function test_the_current_prices_can_be_downloaded_and_uploaded_again(): void
    {
        $admin = User::factory()->admin()->create();
        Product::factory()->create(['sku' => '714905008541', 'price' => 45000.5, 'silver_price' => 50000]);

        $csv = $this->actingAs($admin)->get('/admin/products/import/template?prices=1')->streamedContent();
        $this->assertStringContainsString('45000,50', $csv);

        $this->followingRedirects()->post('/admin/products/import', ['file' => $this->csv($csv)])
            ->assertSee('No hay cambios para aplicar')->assertSee('1 sin cambios');
    }

    private function importRows(string $content): TestResponse
    {
        return $this->import(User::factory()->admin()->create(), $this->csv($content));
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('productos.csv', $content);
    }

    /** Uploads the file, opens the review and applies it. */
    private function import(User $admin, UploadedFile $file): TestResponse
    {
        $review = $this->actingAs($admin)->post('/admin/products/import', ['default_action' => 'upsert', 'file' => $file])
            ->assertSessionHasNoErrors()->headers->get('Location');
        $fingerprint = $this->get($review)->assertOk()->viewData('plan')['fingerprint'];

        return $this->post($review, ['fingerprint' => $fingerprint]);
    }
}
