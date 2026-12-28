<?php

namespace App\Console\Commands;

use App\Modules\Catalog\Models\ProductPhoto;
use App\Modules\Catalog\Services\ProductPhotoResizer;
use Illuminate\Console\Command;
use Throwable;

class GenerateProductPhotoSizes extends Command
{
    protected $signature = 'photos:generate-sizes
        {--dry-run : Solo cuenta las fotos pendientes}
        {--limit=0 : Maximo de fotos a generar (0 = todas)}
        {--force : Vuelve a generar tambien las que ya tienen version ligera}';

    protected $description = 'Crea las versiones ligeras de las fotos de producto que aun no las tienen. No modifica las originales.';

    public function handle(ProductPhotoResizer $resizer): int
    {
        $query = ProductPhoto::query()
            ->when(! $this->option('force'), fn ($query) => $query->whereNull('small_path'));

        if ($this->option('dry-run')) {
            $this->components->info("Fotos pendientes: {$query->count()}. No se genero nada.");

            return self::SUCCESS;
        }

        $limit = max(0, (int) $this->option('limit'));
        $generated = 0;
        $skipped = 0;
        $failed = 0;

        // The limit counts generated photos, so ones that cannot be reduced never block the rest.
        foreach ($query->lazyById(50) as $photo) {
            try {
                $resizer->generate($photo) ? $generated++ : $skipped++;
            } catch (Throwable $exception) {
                $failed++;
                report($exception);
                $this->components->warn("Foto {$photo->id}: {$exception->getMessage()}");
            }

            if ($limit > 0 && $generated >= $limit) {
                break;
            }
        }

        $this->components->info("Generadas: {$generated}. Omitidas (usan la original): {$skipped}. Con error: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
