<?php

namespace App\Modules\Shared\Support;

use Carbon\CarbonImmutable;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PublicMediaUrl
{
    public static function fromPublicDisk(?string $path): string
    {
        $normalizedPath = self::normalize($path);

        $url = '';

        if ($normalizedPath === '') {
            return $url;
        }

        try {
            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk('public');

            $driver = (string) config('filesystems.disks.public.driver', '');
            $ttlMinutes = max(1, (int) config('filesystems.public_media_signed_url_ttl', 20));

            // R2/S3 can be private. Prefer signed URLs and fallback to public URL when unsupported.
            if ($driver === 's3') {
                try {
                    $url = self::signedUrl($disk, $normalizedPath, $ttlMinutes);
                } catch (Throwable) {
                    // Fallback handled below.
                }
            }

            if ($url === '') {
                $url = (string) $disk->url($normalizedPath);
            }
        } catch (Throwable) {
            $url = '';
        }

        return $url;
    }

    /**
     * Sign from the start of a fixed window instead of "now": the URL stays the
     * same for half its lifetime, so browsers reuse the photo they already have.
     * Every URL handed out is still valid for at least the other half.
     */
    private static function signedUrl(FilesystemAdapter $disk, string $path, int $ttlMinutes): string
    {
        $ttl = $ttlMinutes * 60;
        $window = intdiv($ttl, 2);
        $start = intdiv(now()->getTimestamp(), $window) * $window;

        return $disk->temporaryUrl($path, CarbonImmutable::createFromTimestamp($start + $ttl), [
            'start_time' => $start,
            'ResponseCacheControl' => "private, max-age={$window}",
        ]);
    }

    private static function normalize(?string $path): string
    {
        $value = ltrim(trim((string) $path), '/');

        if ($value === '') {
            return '';
        }

        if (str_starts_with($value, 'storage/')) {
            $value = substr($value, strlen('storage/'));
        }

        return $value;
    }
}
