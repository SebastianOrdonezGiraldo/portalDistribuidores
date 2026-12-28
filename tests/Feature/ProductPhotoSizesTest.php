<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Actions\DuplicateProductAction;
use App\Modules\Catalog\Actions\UploadProductPhotoAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPhoto;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ProductPhotoSizesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_uploading_a_photo_creates_light_versions_and_keeps_the_original(): void
    {
        $file = UploadedFile::fake()->createWithContent('foto.png', $this->png(1500, 1000));
        $original = file_get_contents($file->getRealPath());

        $photo = app(UploadProductPhotoAction::class)->execute(Product::factory()->create(), $file);

        $this->assertSame($original, Storage::disk('public')->get($photo->path));
        $this->assertSame([600, 400], $this->dimensions($photo->small_path));
        $this->assertSame([1200, 800], $this->dimensions($photo->large_path));
        $this->assertStringContainsString($photo->small_path, $photo->url('small'));
        $this->assertStringContainsString($photo->large_path, $photo->url('large'));
        $this->assertStringContainsString($photo->path, $photo->url());

        config(['filesystems.product_photo_sizes' => false]);
        $this->assertSame($photo->url(), $photo->url('small'));
    }

    public function test_transparency_is_kept_and_small_photos_are_not_enlarged(): void
    {
        $photo = $this->storedPhoto('chica.png', $this->png(300, 200, transparentCorner: true));

        $this->artisan('photos:generate-sizes')->assertSuccessful();

        $photo->refresh();
        $this->assertSame([300, 200], $this->dimensions($photo->small_path));

        $image = imagecreatefromstring(Storage::disk('public')->get($photo->small_path));
        $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 2, 2))['alpha']);
    }

    public function test_photos_that_cannot_be_reduced_keep_using_the_original(): void
    {
        $photos = [
            $this->storedPhoto('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"/>'),
            $this->storedPhoto('animada.gif', 'GIF89a'),
            $this->storedPhoto('danada.png', 'esto no es una imagen'),
            ProductPhoto::query()->create(['product_id' => Product::factory()->create()->id, 'path' => 'products/photos/no-existe.png']),
        ];
        $good = $this->storedPhoto('buena.png', $this->png(900, 900));

        // Unusable photos come first and must not use up the limit.
        $this->artisan('photos:generate-sizes', ['--limit' => 1])->assertSuccessful();

        foreach ($photos as $photo) {
            $this->assertNull($photo->refresh()->small_path);
            $this->assertSame($photo->url(), $photo->url('small'));
        }

        $this->assertNotNull($good->refresh()->small_path);
    }

    public function test_command_can_preview_and_be_repeated(): void
    {
        $photo = $this->storedPhoto('foto.png', $this->png(900, 900));

        $this->artisan('photos:generate-sizes', ['--dry-run' => true])
            ->expectsOutputToContain('Fotos pendientes: 1')
            ->assertSuccessful();
        $this->assertNull($photo->refresh()->small_path);
        $this->assertCount(1, Storage::disk('public')->allFiles());

        $this->artisan('photos:generate-sizes')->expectsOutputToContain('Generadas: 1')->assertSuccessful();
        $this->artisan('photos:generate-sizes')->expectsOutputToContain('Generadas: 0')->assertSuccessful();

        Storage::disk('public')->delete($photo->refresh()->small_path);
        $this->artisan('photos:generate-sizes', ['--force' => true])->assertSuccessful();
        Storage::disk('public')->assertExists($photo->small_path);
    }

    public function test_deleting_a_photo_removes_its_light_versions(): void
    {
        $photo = $this->storedPhoto('foto.png', $this->png(900, 900));
        $this->artisan('photos:generate-sizes')->assertSuccessful();

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin]))
            ->delete(route('admin.products.photos.destroy', [$photo->product_id, $photo]))
            ->assertRedirect();

        $this->assertModelMissing($photo);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_duplicated_product_gets_its_own_light_versions(): void
    {
        $photo = $this->storedPhoto('foto.png', $this->png(900, 900));
        $this->artisan('photos:generate-sizes')->assertSuccessful();

        $copy = app(DuplicateProductAction::class)->execute($photo->product)->photos()->firstOrFail();

        $this->assertNotNull($copy->small_path);
        $this->assertNotSame($photo->refresh()->small_path, $copy->small_path);
        Storage::disk('public')->assertExists([$photo->small_path, $copy->small_path]);
    }

    public function test_upload_works_when_the_queue_is_down(): void
    {
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('cola caida'));

        $photo = app(UploadProductPhotoAction::class)->execute(
            Product::factory()->create(),
            UploadedFile::fake()->createWithContent('foto.png', $this->png(900, 900)),
        );

        $this->assertNull($photo->small_path);
        Storage::disk('public')->assertExists($photo->path);
    }

    public function test_pages_show_the_light_versions(): void
    {
        $photo = $this->storedPhoto('foto.png', $this->png(1500, 1500));
        $this->artisan('photos:generate-sizes')->assertSuccessful();
        $photo->refresh();

        $this->get(route('catalog.index'))->assertOk()->assertSee($photo->small_path)->assertDontSee($photo->path);
        $this->get(route('products.show', $photo->product_id))->assertOk()->assertSee($photo->large_path)->assertDontSee($photo->path);
    }

    private function storedPhoto(string $name, string $contents): ProductPhoto
    {
        Storage::disk('public')->put("products/photos/{$name}", $contents);

        return ProductPhoto::query()->create([
            'product_id' => Product::factory()->create(['is_active' => true])->id,
            'path' => "products/photos/{$name}",
            'photo_width' => 900,
            'photo_height' => 900,
            'is_primary' => true,
        ]);
    }

    private function png(int $width, int $height, bool $transparentCorner = false): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        // Grain like a real photo's: a flat PNG would already be lighter than any WebP.
        mt_srand(7);

        for ($x = 0; $x < $width; $x += 2) {
            for ($y = 0; $y < $height; $y += 2) {
                $grain = mt_rand(0, 40);
                imagefilledrectangle($image, $x, $y, $x + 1, $y + 1, ((100 + $grain) << 16) | ((140 + $grain) << 8) | (180 + $grain));
            }
        }

        if ($transparentCorner) {
            imagefilledrectangle($image, 0, 0, 80, 80, imagecolorallocatealpha($image, 0, 0, 0, 127));
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** @return array{0:int,1:int} */
    private function dimensions(?string $path): array
    {
        $this->assertNotNull($path);
        $size = getimagesizefromstring(Storage::disk('public')->get($path));

        return [$size[0], $size[1]];
    }
}
