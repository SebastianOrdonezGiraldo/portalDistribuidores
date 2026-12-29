<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Deletes a product only while it was never ordered. After that its history belongs
 * to the orders, so it can only be deactivated.
 */
final class ProductRemover
{
    /** @return bool false when the product appears in orders and was left as it was */
    public function remove(Product $product): bool
    {
        $files = DB::transaction(function () use ($product): ?array {
            // Same lock as checkout: an order cannot take it between the check and the delete.
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->first();

            if ($locked === null) {
                return [];
            }

            if ($this->wasOrdered($locked)) {
                return null;
            }

            $files = $this->files($locked);
            $locked->delete();

            return $files;
        });

        if ($files === null) {
            return false;
        }

        foreach ($files as [$disk, $path]) {
            try {
                Storage::disk($disk)->delete($path);
            } catch (Throwable $exception) {
                // The product is gone already; a leftover file harms nobody.
                Log::warning('No se pudo borrar un archivo de un producto eliminado.', ['disk' => $disk, 'path' => $path, 'error' => $exception->getMessage()]);
            }
        }

        return true;
    }

    public function wasOrdered(Product $product): bool
    {
        return $product->orderItems()->exists() || $product->inventoryHolds()->exists();
    }

    /** @return list<array{string, string}> disk and path */
    private function files(Product $product): array
    {
        $files = [];

        foreach ($product->photos()->get() as $photo) {
            foreach ($photo->storedPaths() as $path) {
                $files[] = ['public', $path];
            }
        }

        foreach ($product->documents()->get() as $document) {
            foreach (array_unique([$document->storageDisk(), 'public']) as $disk) {
                $files[] = [$disk, (string) $document->path];
            }
        }

        return $files;
    }
}
