<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Models\ProductPhoto;
use App\Modules\Catalog\Services\ProductPhotoResizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

class GenerateProductPhotoSizesJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly int $photoId) {}

    /**
     * Queue the work once the photo is saved. A queue problem is reported but never
     * breaks the upload: the photo keeps showing its original.
     */
    public static function queueFor(ProductPhoto $photo): void
    {
        $photoId = (int) $photo->id;

        DB::afterCommit(static fn () => rescue(static fn () => Bus::dispatch(new self($photoId))));
    }

    public function handle(ProductPhotoResizer $resizer): void
    {
        $photo = ProductPhoto::query()->find($this->photoId);

        if ($photo !== null) {
            $resizer->generate($photo);
        }
    }
}
