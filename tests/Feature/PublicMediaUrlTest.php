<?php

namespace Tests\Feature;

use App\Modules\Shared\Support\PublicMediaUrl;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicMediaUrlTest extends TestCase
{
    public function test_signed_urls_stay_the_same_so_browsers_can_cache_photos(): void
    {
        config([
            'filesystems.public_media_signed_url_ttl' => 60,
            'filesystems.disks.public' => [
                'driver' => 's3', 'key' => 'test', 'secret' => 'test', 'region' => 'auto', 'bucket' => 'media',
                'endpoint' => 'https://media.example.test', 'use_path_style_endpoint' => true,
            ],
        ]);
        Storage::forgetDisk('public');

        Carbon::setTestNow('2026-12-22 10:01:00 UTC');
        $first = PublicMediaUrl::fromPublicDisk('products/a.png');
        Carbon::setTestNow('2026-12-22 10:29:00 UTC');
        $sameWindow = PublicMediaUrl::fromPublicDisk('products/a.png');
        Carbon::setTestNow('2026-12-22 10:31:00 UTC');
        $nextWindow = PublicMediaUrl::fromPublicDisk('products/a.png');

        $this->assertSame($first, $sameWindow);
        $this->assertNotSame($first, $nextWindow);

        parse_str((string) parse_url($first, PHP_URL_QUERY), $query);
        $this->assertSame('20261222T100000Z', $query['X-Amz-Date']);
        $this->assertSame('3600', $query['X-Amz-Expires']);
        $this->assertSame('private, max-age=1800', $query['response-cache-control']);
        $this->assertArrayNotHasKey('start_time', $query);
    }
}
