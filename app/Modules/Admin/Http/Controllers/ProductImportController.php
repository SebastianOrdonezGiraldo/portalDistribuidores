<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Catalog\Http\Requests\ImportProductsRequest;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\ProductBulkImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV import in three steps: upload, review what would change, apply.
 *
 * The file waits in the private local disk, in a folder of its own user.
 */
class ProductImportController extends Controller
{
    private const DISK = 'local';

    private const KEEP_HOURS = 24;

    public function create(): View
    {
        $this->authorize('create', Product::class);

        return view('admin.products.import');
    }

    /**
     * Descargar plantilla de importacion de productos.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @queryParam prices boolean Incluye los productos actuales con sus precios. Example: true
     *
     * @response 200 {"content":"Descarga CSV plantilla"}
     * @response 403 {"message":"No autorizado"}
     */
    public function downloadTemplate(Request $request): StreamedResponse
    {
        $this->authorize('create', Product::class);

        $withPrices = $request->boolean('prices');

        return response()->streamDownload(function () use ($withPrices): void {
            $output = fopen('php://output', 'wb');

            if (! is_resource($output)) {
                return;
            }

            $write = fn (array $row) => fputcsv($output, $row, ';', '"', '');
            fwrite($output, "\xEF\xBB\xBF");

            if (! $withPrices) {
                $write(['sku', 'nombre', 'marca', 'descripcion', 'categoria', 'precio_oro', 'precio_plata', 'stock', 'activo', 'iva_excluido']);
                fclose($output);

                return;
            }

            $price = fn (string|float|null $value): string => str_replace(',00', '', number_format((float) $value, 2, ',', ''));
            $write(['sku', 'nombre', 'precio_oro', 'precio_plata']);

            foreach (Product::query()->orderBy('name')->get(['sku', 'name', 'price', 'silver_price']) as $product) {
                // Excel turns long numeric SKUs into 7,14E+11 unless they are written as text.
                $sku = preg_match('/^(?:0\d*|\d{11,})$/', $product->sku) === 1 ? "=\"{$product->sku}\"" : $product->sku;
                $write([$sku, $product->name, $price($product->price), $price($product->silver_price)]);
            }

            fclose($output);
        }, $withPrices ? 'precios_productos.csv' : 'plantilla_import_productos.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Subir CSV de productos para revisarlo.
     *
     * No modifica productos: guarda el archivo y lleva a la revision previa.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @bodyParam file file required Archivo CSV.
     * @bodyParam default_action string Accion por defecto: upsert, create, update. Example: upsert
     *
     * @response 302 {"redirect":"admin.products.import.review"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Archivo o datos invalidos"}
     */
    public function store(ImportProductsRequest $request): RedirectResponse
    {
        $this->authorize('create', Product::class);

        $this->deleteOldFiles();
        $token = (string) Str::uuid();
        $request->file('file')->storeAs(dirname($this->path($request, $token)), $token.'.csv', self::DISK);

        return redirect()->route('admin.products.import.review', [
            'token' => $token,
            'action' => (string) $request->input('default_action', 'upsert'),
        ]);
    }

    /**
     * Revisar que cambiaria con el archivo subido.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @response 200 {"content":"Vista HTML con los cambios por fila"}
     * @response 403 {"message":"No autorizado"}
     */
    public function review(Request $request, string $token, ProductBulkImportService $importService): View|RedirectResponse
    {
        $this->authorize('create', Product::class);

        if (! Storage::disk(self::DISK)->exists($this->path($request, $token))) {
            return $this->fileGone();
        }

        $plan = $importService->preview(
            Storage::disk(self::DISK)->path($this->path($request, $token)),
            $this->defaultAction($request),
        );

        if ($plan['error'] !== null) {
            Storage::disk(self::DISK)->delete($this->path($request, $token));

            return redirect()->route('admin.products.import.create')->withErrors(['file' => $plan['error']]);
        }

        return view('admin.products.import-review', [
            'plan' => $plan,
            'rows' => collect($plan['rows'])->groupBy('action'),
            'token' => $token,
            'defaultAction' => $this->defaultAction($request),
        ]);
    }

    /**
     * Aplicar la importacion revisada.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @bodyParam fingerprint string required Huella de la revision que se aprueba.
     *
     * @response 302 {"redirect":"admin.products.index"}
     * @response 403 {"message":"No autorizado"}
     */
    public function apply(Request $request, string $token, ProductBulkImportService $importService): RedirectResponse
    {
        $this->authorize('create', Product::class);

        $disk = Storage::disk(self::DISK);
        $path = $this->path($request, $token);

        if (! $disk->exists($path)) {
            return $this->fileGone();
        }

        $action = $this->defaultAction($request);

        // Only what the person saw gets applied.
        if (! hash_equals($importService->preview($disk->path($path), $action)['fingerprint'], (string) $request->input('fingerprint'))) {
            return redirect()
                ->route('admin.products.import.review', ['token' => $token, 'action' => $action])
                ->with('warning', 'Algunos productos cambiaron mientras revisabas. Mira de nuevo la lista antes de aplicar.');
        }

        $report = $importService->apply($disk->path($path), $action);
        $disk->delete($path);

        $count = fn (int $total, string $one, string $many): string => number_format($total, 0, ',', '.').' '.($total === 1 ? $one : $many);

        return redirect()
            ->route('admin.products.index')
            ->with('status', 'Importación lista: '
                .$count($report['updated'], 'producto actualizado', 'productos actualizados').' y '
                .$count($report['created'], 'creado', 'creados').'.')
            ->with('importReport', $report);
    }

    private function path(Request $request, string $token): string
    {
        return "product-imports/{$request->user()?->id}/{$token}.csv";
    }

    private function defaultAction(Request $request): string
    {
        $action = (string) $request->input('action', 'upsert');

        return in_array($action, ['upsert', 'create', 'update'], true) ? $action : 'upsert';
    }

    private function fileGone(): RedirectResponse
    {
        return redirect()
            ->route('admin.products.import.create')
            ->with('warning', 'Esa importación ya se aplicó o venció. Sube el archivo de nuevo.');
    }

    private function deleteOldFiles(): void
    {
        $disk = Storage::disk(self::DISK);
        $limit = now()->subHours(self::KEEP_HOURS)->getTimestamp();

        foreach ($disk->allFiles('product-imports') as $file) {
            if ($disk->lastModified($file) < $limit) {
                $disk->delete($file);
            }
        }
    }
}
