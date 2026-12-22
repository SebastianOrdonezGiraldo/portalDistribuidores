<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Models\ProductPhoto;
use GdImage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Creates the light WebP versions of a product photo. The original file is only read.
 */
class ProductPhotoResizer
{
    /** Column => longest side in pixels, WebP quality. */
    private const VERSIONS = [
        'small_path' => ['size' => 600, 'quality' => 80],
        'large_path' => ['size' => 1200, 'quality' => 82],
    ];

    /** Decoding needs about 4 bytes per pixel, so larger photos could exhaust the worker. */
    private const MAX_PIXELS = 25_000_000;

    /**
     * @return bool false when the photo has to keep using its original
     */
    public function generate(ProductPhoto $photo): bool
    {
        $path = (string) $photo->path;
        $disk = Storage::disk('public');

        if ($path === '' || ! self::supports($path) || ! $disk->exists($path)) {
            return false;
        }

        $original = (string) $disk->get($path);
        $image = $this->decode($original);

        if ($image === null) {
            return false;
        }

        $paths = [];

        foreach (self::VERSIONS as $column => $version) {
            $contents = $this->encode($image, $version['size'], $version['quality']);

            if ($contents === '' || strlen($contents) >= strlen($original)) {
                continue;
            }

            $target = 'products/photos/sizes/'.pathinfo($path, PATHINFO_FILENAME)."-{$version['size']}.webp";

            if (! $disk->put($target, $contents)) {
                throw new RuntimeException("No fue posible guardar la version ligera de la foto {$photo->id}.");
            }

            $paths[$column] = $target;
        }

        if ($paths === []) {
            return false;
        }

        // The photo may have been deleted while this was running.
        if (ProductPhoto::query()->whereKey($photo->id)->where('path', $path)->update($paths) === 0) {
            $disk->delete(array_values($paths));

            return false;
        }

        $photo->refresh();

        return true;
    }

    /** SVG is already light and GIF would lose its animation. */
    public static function supports(string $path): bool
    {
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp', 'avif'], true);
    }

    private function decode(string $contents): ?GdImage
    {
        $info = @getimagesizefromstring($contents);

        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limit > 0 && $limit < 268_435_456) {
            ini_set('memory_limit', '256M');
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            return null;
        }

        return $info[2] === IMAGETYPE_JPEG ? $this->upright($image, $contents) : $image;
    }

    /**
     * Phone photos are stored sideways with a note on how to turn them; WebP output loses that note.
     */
    private function upright(GdImage $image, string $contents): ?GdImage
    {
        if (! str_contains(substr($contents, 0, 65536), "Exif\0\0")) {
            return $image;
        }

        if (! function_exists('exif_read_data')) {
            return null;
        }

        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            return null;
        }

        fwrite($stream, $contents);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            0, 1 => $image,
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => false,
        };

        return $rotated === false ? null : $rotated;
    }

    private function encode(GdImage $image, int $maxSide, int $quality): string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxSide / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        $encoded = imagewebp($canvas, null, $quality);
        $contents = (string) ob_get_clean();

        return $encoded ? $contents : '';
    }
}
