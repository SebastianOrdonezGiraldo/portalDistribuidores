<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Enums\PriceChangeSource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\ProductCsvReader;
use App\Modules\Categories\Models\Category;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Shared\Support\NumberInput;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Imports products from a CSV file in two steps: preview() says what each row would
 * do and apply() does it.
 *
 * Only the columns the file brings are touched, and an empty cell never erases what
 * the product already has. Units of products managed by ContaPyme are ignored.
 *
 * @phpstan-type Change array{field: string, label: string, from: string|null, to: string}
 * @phpstan-type PlannedRow array{row: int, sku: string, name: string, action: 'create'|'update'|'unchanged'|'error', attributes: array<string, mixed>, changes: list<Change>, notices: list<string>, error: string|null}
 * @phpstan-type Plan array{error: string|null, ignored_columns: list<string>, skipped: int, rows: list<PlannedRow>, fingerprint: string}
 * @phpstan-type Report array{ok: bool, total_rows: int, processed_rows: int, created: int, updated: int, unchanged: int, skipped: int, errors: list<array{row: int, sku: string, message: string}>}
 */
class ProductBulkImportService
{
    private const LABELS = [
        'name' => 'Nombre',
        'brand' => 'Marca',
        'description' => 'Descripción',
        'category_id' => 'Categoría',
        'price' => 'Precio Oro',
        'silver_price' => 'Precio Plata',
        'stock' => 'Stock',
        'is_active' => 'Publicado',
        'is_vat_excluded' => 'Excluido de IVA',
    ];

    /** A price that moves more than this is usually a typing mistake. */
    private const BIG_PRICE_CHANGE = 0.5;

    /** @var array<int, string> */
    private array $categoryNames = [];

    /** @var array<string, int|null> null when two categories share it */
    private array $categoryLookup = [];

    public function __construct(private readonly ProductCsvReader $reader) {}

    /** @return Plan */
    public function preview(string $path, string $defaultAction = 'upsert'): array
    {
        $this->loadCategories();
        $file = $this->reader->read($path);
        $products = Product::query()
            ->withCount(['variants as active_variants_count' => fn ($query) => $query->where('is_active', true)])
            ->whereIn('sku', array_column(array_column($file['rows'], 'cells'), 'sku'))
            ->get()
            ->keyBy('sku');
        $seen = [];
        $rows = [];

        foreach ($file['rows'] as ['row' => $number, 'cells' => $cells]) {
            $sku = $cells['sku'] ?? '';
            $rows[] = isset($seen[$sku]) && $sku !== ''
                ? $this->failed($number, $cells, "El SKU está repetido: ya aparece en la fila {$seen[$sku]}.")
                : $this->plan($number, $cells, $products->get($sku), $defaultAction);
            $seen[$sku] ??= $number;
        }

        return [
            'error' => $file['error'],
            'ignored_columns' => $file['ignored_columns'],
            'skipped' => $file['skipped'],
            'rows' => $rows,
            // Changes when the file or the products behind it do.
            'fingerprint' => hash('sha256', (string) json_encode($rows, JSON_PARTIAL_OUTPUT_ON_ERROR)),
        ];
    }

    /** @return Report */
    public function apply(string $path, string $defaultAction = 'upsert'): array
    {
        $plan = $this->preview($path, $defaultAction);
        $report = [
            'ok' => true,
            'total_rows' => count($plan['rows']),
            'processed_rows' => 0,
            'created' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'skipped' => $plan['skipped'],
            'errors' => $plan['error'] !== null ? [['row' => 1, 'sku' => '', 'message' => $plan['error']]] : [],
        ];

        foreach ($plan['rows'] as $row) {
            if ($row['action'] === 'error') {
                $report['errors'][] = ['row' => $row['row'], 'sku' => $row['sku'], 'message' => (string) $row['error']];

                continue;
            }

            try {
                if ($row['action'] !== 'unchanged') {
                    // Each row on its own: a failed one must not undo or block the others.
                    DB::transaction(fn () => ProductPriceHistory::from(PriceChangeSource::Import, fn () => $this->save($row)));
                }

                $report[['create' => 'created', 'update' => 'updated', 'unchanged' => 'unchanged'][$row['action']]]++;
                $report['processed_rows']++;
            } catch (Throwable $exception) {
                report($exception);
                $report['errors'][] = ['row' => $row['row'], 'sku' => $row['sku'], 'message' => 'No se pudo guardar esta fila. Los demás productos no se afectaron.'];
            }
        }

        $report['ok'] = $report['errors'] === [];

        return $report;
    }

    /** @param PlannedRow $row */
    private function save(array $row): void
    {
        if ($row['action'] === 'create') {
            Product::query()->create($row['attributes']);

            return;
        }

        $product = Product::query()->where('sku', $row['sku'])->lockForUpdate()->firstOrFail();
        $attributes = $row['attributes'];

        if ($product->isStockManagedByContaPyme()) {
            unset($attributes['stock']);
        }

        $previousStock = (float) ($product->stock ?? 0);
        $product->update($attributes);

        if (array_key_exists('stock', $attributes)) {
            StockMovement::record(
                product: $product,
                previousStock: $previousStock,
                newStock: (float) $product->stock,
                source: 'admin_import',
                user: Auth::user(),
            );
        }
    }

    /**
     * @param  array<string, string>  $cells
     * @return PlannedRow
     */
    private function plan(int $number, array $cells, ?Product $product, string $defaultAction): array
    {
        $sku = $cells['sku'] ?? '';

        if (preg_match('/^\d+(?:[.,]\d+)?E\+\d+$/i', $sku) === 1) {
            return $this->failed($number, $cells, 'Excel cambió este SKU por un número corto. Deja la columna SKU como texto y vuelve a escribirlo.');
        }

        $action = strtolower($cells['action'] ?? '');
        $action = in_array($action, ['upsert', 'create', 'update'], true) ? $action : $defaultAction;

        if ($product !== null && $action === 'create') {
            return $this->failed($number, $cells, 'Ya existe un producto con este SKU.');
        }

        if ($product === null && $action === 'update' && $sku !== '') {
            return $this->failed($number, $cells, 'No existe un producto con este SKU.');
        }

        [$attributes, $error] = $this->attributes($cells, $product === null);

        if ($error !== null) {
            return $this->failed($number, $cells, $error);
        }

        $notices = [];

        if ($product?->isStockManagedByContaPyme() && isset($attributes['stock'])) {
            if ((float) $attributes['stock'] !== (float) $product->stock) {
                $notices[] = 'El stock no cambia: lo administra ContaPyme.';
            }
            unset($attributes['stock']);
        }

        if ((int) ($product->active_variants_count ?? 0) > 0) {
            if (array_intersect_key($attributes, ['price' => 1, 'silver_price' => 1, 'stock' => 1]) !== []) {
                $notices[] = 'Tiene opciones: sus precios y su stock se cambian al editar el producto.';
            }
            unset($attributes['price'], $attributes['silver_price'], $attributes['stock']);
        }

        if ($product === null) {
            if (! isset($attributes['silver_price'])) {
                $attributes['silver_price'] = $attributes['price'];
                $notices[] = 'No trae Precio Plata: queda igual al Precio Oro.';
            }
            $attributes += ['is_active' => true];
        }

        $changes = $this->changes($attributes, $product);
        $touchesPrice = array_intersect(array_column($changes, 'field'), ['price', 'silver_price']) !== [];

        return [
            'row' => $number,
            'sku' => $sku,
            'name' => (string) ($attributes['name'] ?? $product?->name),
            'action' => match (true) {
                $product === null => 'create',
                $changes === [] => 'unchanged',
                default => 'update',
            },
            'attributes' => $product === null ? $attributes : array_intersect_key($attributes, array_flip(array_column($changes, 'field'))),
            'changes' => $changes,
            'notices' => [...$notices, ...($touchesPrice ? $this->priceNotices($attributes, $product) : [])],
            'error' => null,
        ];
    }

    /**
     * Only what the row brings, already converted. New products need name, category and price.
     *
     * @param  array<string, string>  $cells
     * @return array{0: array<string, mixed>, 1: string|null}
     */
    private function attributes(array $cells, bool $isNew): array
    {
        $attributes = ['sku' => $cells['sku'] ?? ''];

        foreach (self::LABELS as $field => $label) {
            $value = $cells[$field] ?? '';

            if ($value === '') {
                continue;
            }

            $converted = match ($field) {
                'price', 'silver_price', 'stock' => NumberInput::parse($value),
                'is_active', 'is_vat_excluded' => $this->boolean($value),
                'category_id' => $this->categoryId($value),
                default => $value,
            };

            if ($converted === null) {
                return [[], match ($field) {
                    'category_id' => "No existe la categoría «{$value}».",
                    'is_active', 'is_vat_excluded' => "{$label}: escribe sí o no.",
                    default => "{$label}: «{$value}» no es un número.",
                }];
            }

            $attributes[$field] = is_float($converted) ? round($converted, 2) : $converted;
        }

        $required = $isNew ? 'required' : 'sometimes';
        $validator = Validator::make($attributes, [
            'sku' => ['required', 'string', 'max:80'],
            'name' => [$required, 'string', 'max:160'],
            'brand' => ['sometimes', 'string', 'max:120'],
            'description' => ['sometimes', 'string', 'max:4000'],
            'category_id' => [$required, 'integer'],
            'price' => [$required, 'numeric', 'min:0', 'max:9999999'],
            'silver_price' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
            'stock' => ['sometimes', 'numeric', 'min:0', 'max:9999999'],
        ], [
            'sku.required' => 'Falta el SKU.',
            'required' => 'Es un producto nuevo y falta: :attribute.',
            'min' => ':attribute no puede ser negativo.',
            'max.numeric' => ':attribute no puede pasar de 9.999.999.',
            'max.string' => ':attribute no puede pasar de :max caracteres.',
        ], self::LABELS + ['sku' => 'SKU']);

        return [$attributes, $validator->fails() ? implode(' ', $validator->errors()->all()) : null];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<Change>
     */
    private function changes(array $attributes, ?Product $product): array
    {
        $changes = [];

        foreach (self::LABELS as $field => $label) {
            if (! array_key_exists($field, $attributes)) {
                continue;
            }

            $from = $product?->getAttribute($field);
            $to = $attributes[$field];
            $same = match (true) {
                $product === null => false,
                $from === null => false,
                is_float($to) => round((float) $from, 2) === $to,
                default => $from === $to,
            };

            if (! $same) {
                $changes[] = [
                    'field' => $field,
                    'label' => $label,
                    'from' => $product === null ? null : $this->display($field, $from),
                    'to' => $this->display($field, $to),
                ];
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function priceNotices(array $attributes, ?Product $product): array
    {
        $gold = (float) ($attributes['price'] ?? $product?->price);
        $silver = (float) ($attributes['silver_price'] ?? $product?->silver_price);
        $notices = [];

        if ($gold <= 0 || $silver <= 0) {
            $notices[] = 'Queda con un precio en $0: no se podrá pedir.';
        } elseif ($silver < $gold) {
            $notices[] = 'El Precio Plata queda más bajo que el Oro.';
        }

        foreach (['price' => 'Oro', 'silver_price' => 'Plata'] as $field => $tier) {
            $before = (float) $product?->getAttribute($field);

            if ($before > 0 && isset($attributes[$field]) && $attributes[$field] > 0
                && abs($attributes[$field] - $before) / $before > self::BIG_PRICE_CHANGE) {
                $notices[] = "El Precio {$tier} cambia más del 50 %.";
            }
        }

        return $notices;
    }

    private function display(string $field, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => 'vacío',
            $field === 'price', $field === 'silver_price' => '$'.number_format((float) $value, fmod((float) $value, 1.0) === 0.0 ? 0 : 2, ',', '.'),
            $field === 'stock' => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ','),
            $field === 'category_id' => $this->categoryNames[(int) $value] ?? 'Sin categoría',
            is_bool($value) => $value ? 'sí' : 'no',
            default => Str::limit((string) $value, 80),
        };
    }

    /**
     * @param  array<string, string>  $cells
     * @return PlannedRow
     */
    private function failed(int $number, array $cells, string $error): array
    {
        return [
            'row' => $number,
            'sku' => $cells['sku'] ?? '',
            'name' => $cells['name'] ?? '',
            'action' => 'error',
            'attributes' => [],
            'changes' => [],
            'notices' => [],
            'error' => $error,
        ];
    }

    private function boolean(string $value): ?bool
    {
        return match (mb_strtolower($value)) {
            '1', 'true', 'verdadero', 'si', 'sí', 'yes', 'y' => true,
            '0', 'false', 'falso', 'no', 'n' => false,
            default => null,
        };
    }

    /** By ID, slug or name. */
    private function categoryId(string $value): ?int
    {
        if (ctype_digit($value)) {
            return isset($this->categoryNames[(int) $value]) ? (int) $value : null;
        }

        return $this->categoryLookup[$this->lookupKey($value)] ?? null;
    }

    private function loadCategories(): void
    {
        $this->categoryNames = [];
        $slugs = [];
        $names = [];

        foreach (Category::query()->orderBy('id')->get(['id', 'slug', 'name']) as $category) {
            $id = (int) $category->id;
            $name = $this->lookupKey((string) $category->name);
            $this->categoryNames[$id] = (string) $category->name;
            $slugs[$this->lookupKey((string) $category->slug)] = $id;
            $names[$name] = array_key_exists($name, $names) ? null : $id;
        }

        $this->categoryLookup = $slugs + $names;
    }

    private function lookupKey(string $value): string
    {
        return Str::of($value)->squish()->lower()->ascii()->toString();
    }
}
