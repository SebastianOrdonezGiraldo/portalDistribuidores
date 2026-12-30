<?php

namespace App\Modules\Documents\Services;

use App\Modules\Catalog\Models\ProductDocument;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Tells whether the file of a protected document is really stored, so the product
 * page never offers one that cannot be downloaded.
 */
class DocumentFileFinder
{
    /**
     * The answer is remembered: asking R2 on every visit would slow the page down.
     * A missing file is asked again soon, in case it is restored.
     */
    public function isAvailable(ProductDocument $document): bool
    {
        $key = $this->cacheKey($document);
        $known = Cache::get($key);

        if ($known !== null) {
            return $known === 'yes';
        }

        try {
            $available = $this->isStored($document);
        } catch (Throwable $exception) {
            // Storage did not answer: that does not mean the file is gone.
            Log::warning('document.availability_check_failed', [
                'product_document_id' => $document->id,
                'message' => $exception->getMessage(),
            ]);
            Cache::put($key, 'yes', now()->addMinute());

            return true;
        }

        $available
            ? Cache::put($key, 'yes', now()->addDay())
            : $this->rememberMissing($document);

        return $available;
    }

    /** The product page stops offering it from the next visit. */
    public function rememberMissing(ProductDocument $document): void
    {
        Cache::put($this->cacheKey($document), 'no', now()->addMinutes(10));
    }

    private function isStored(ProductDocument $document): bool
    {
        $path = trim((string) $document->path, " \t\n\r\0\x0B/");

        // Older files can still be on the public disk; the download falls back to it too.
        return $path !== ''
            && (Storage::disk($document->storageDisk())->exists($path) || Storage::disk('public')->exists($path));
    }

    /** A new upload has a new path, so it never inherits the answer of the old file. */
    private function cacheKey(ProductDocument $document): string
    {
        return 'product-document-file:'.hash('sha256', $document->storageDisk().'|'.$document->path);
    }
}
