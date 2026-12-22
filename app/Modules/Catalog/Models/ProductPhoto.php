<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Shared\Support\PublicMediaUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class ProductPhoto extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'path',
        'small_path',
        'large_path',
        'photo_width',
        'photo_height',
        'is_primary',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'photo_width' => 'integer',
            'photo_height' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Light version for cards ("small") or the product page ("large"); the original when there is none.
     *
     * @param  'small'|'large'|'original'  $size
     */
    public function url(string $size = 'original'): string
    {
        $light = match ($size) {
            'small' => $this->small_path,
            'large' => $this->large_path,
            default => null,
        };

        $useLight = filled($light) && (bool) config('filesystems.product_photo_sizes', true);

        return PublicMediaUrl::fromPublicDisk($useLight ? $light : $this->path);
    }

    /**
     * @return list<string>
     */
    public function storedPaths(): array
    {
        return array_values(array_filter([$this->path, $this->small_path, $this->large_path]));
    }

    /**
     * @return array{width:int,height:int}
     */
    public function resolvedDimensions(): array
    {
        $width = (int) ($this->photo_width ?? 0);
        $height = (int) ($this->photo_height ?? 0);

        if ($width > 0 && $height > 0) {
            return ['width' => $width, 'height' => $height];
        }

        $detected = $this->detectDimensionsFromStorage();

        if ($detected !== null) {
            if ($this->exists) {
                $this->forceFill([
                    'photo_width' => $detected['width'],
                    'photo_height' => $detected['height'],
                ])->saveQuietly();
            }

            return $detected;
        }

        // Fallback safe ratio to keep reserved space if metadata cannot be resolved.
        return ['width' => 1200, 'height' => 1200];
    }

    /**
     * @return array{width:int,height:int}|null
     */
    private function detectDimensionsFromStorage(): ?array
    {
        $path = ltrim(trim((string) $this->path), '/');

        if ($path === '') {
            return null;
        }

        $cacheKey = 'catalog.photo_dimensions.'.sha1($path);

        return Cache::remember($cacheKey, now()->addDays(7), static function () use ($path): ?array {
            $disk = Storage::disk('public');

            if (! $disk->exists($path)) {
                return null;
            }

            $bytes = $disk->get($path);

            if ($bytes === '') {
                return null;
            }

            $size = @getimagesizefromstring($bytes);

            if (is_array($size) && isset($size[0], $size[1]) && $size[0] > 0 && $size[1] > 0) {
                return [
                    'width' => (int) $size[0],
                    'height' => (int) $size[1],
                ];
            }

            return self::parseSvgDimensions($bytes);
        });
    }

    /**
     * @return array{width:int,height:int}|null
     */
    private static function parseSvgDimensions(string $svg): ?array
    {
        if (! str_contains(strtolower($svg), '<svg')) {
            return null;
        }

        if (preg_match('/viewBox\s*=\s*["\'][^"\']*\s([\d.]+)\s([\d.]+)["\']/i', $svg, $matches) === 1) {
            $width = (int) round((float) $matches[1]);
            $height = (int) round((float) $matches[2]);

            if ($width > 0 && $height > 0) {
                return ['width' => $width, 'height' => $height];
            }
        }

        if (
            preg_match('/\bwidth\s*=\s*["\']([\d.]+)(?:px)?["\']/i', $svg, $widthMatch) === 1
            && preg_match('/\bheight\s*=\s*["\']([\d.]+)(?:px)?["\']/i', $svg, $heightMatch) === 1
        ) {
            $width = (int) round((float) $widthMatch[1]);
            $height = (int) round((float) $heightMatch[1]);

            if ($width > 0 && $height > 0) {
                return ['width' => $width, 'height' => $height];
            }
        }

        return null;
    }
}
