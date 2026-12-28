<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Pricing\SalePrice;
use App\Modules\Orders\Services\Cart\CartService;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Adds a typed or pasted list ("SKU quantity" per line) to the cart.
 *
 * Good lines are added even when others fail; each failed line comes back with
 * its reason so the buyer can fix it and send only that one again.
 */
class AddSkuListToCartAction
{
    public const MAX_LINES = 200;

    private const MAX_QTY = 10000;

    /** "1.500" is 1500. */
    private const THOUSANDS = '/^\d{1,3}(?:[.,]\d{3})+$/';

    public function __construct(private readonly CartService $cart) {}

    /**
     * @return array{added: int, rejected: list<array{text: string, reason: string, url: string|null}>}
     */
    public function execute(string $list): array
    {
        $productIds = $this->productIdsBySku();
        $lines = $this->lines($list)->map(fn (string $text): array => [
            'text' => $text,
            ...$this->read($text, $productIds),
        ]);
        $products = Product::active()->with('variants')
            ->findMany($lines->pluck('product_id')->filter()->unique())
            ->keyBy('id');
        $inCart = $this->cart->items()->groupBy(fn (array $item): int => $item['product']->id)
            ->map(fn (Collection $items): int => (int) $items->sum('qty'))->all();
        $added = [];
        $rejected = [];

        foreach ($lines as $line) {
            $product = $products->get($line['product_id']);
            $reason = $line['reason'];
            $url = null;

            if ($reason === null && $product instanceof Product) {
                if ($product->hasConfigurableVariants()) {
                    $reason = 'Tiene varias opciones: elígela en su página.';
                    $url = route('products.show', $product);
                } else {
                    $reason = $this->add($product, $line['qty'], $inCart[$product->id] ?? 0);
                }
            }

            if ($reason !== null || ! $product instanceof Product) {
                $rejected[] = ['text' => $line['text'], 'reason' => $reason ?? 'Ya no está disponible.', 'url' => $url];

                continue;
            }

            $inCart[$product->id] = ($inCart[$product->id] ?? 0) + $line['qty'];
            $added[$product->id] = true;
        }

        return ['added' => count($added), 'rejected' => $rejected];
    }

    /** @return Collection<int, non-empty-string> */
    private function lines(string $list): Collection
    {
        return Str::of($list)->split('/\R/u')
            ->map(fn (string $line): string => trim($line, " \t;,\u{A0}\u{FEFF}"))
            ->filter(fn (string $line): bool => $line !== '')
            ->values()
            // A pasted table usually brings its headings.
            ->reject(fn (string $line, int $index): bool => $index === 0 && preg_match('/^(sku|c[oó]digo|ref|referencia)\b\D*$/iu', $line) === 1)
            ->values();
    }

    /**
     * @param  array<string, int|null>  $productIds
     * @return array{product_id: int|null, qty: int, reason: string|null}
     */
    private function read(string $text, array $productIds): array
    {
        $fail = fn (string $reason): array => ['product_id' => null, 'qty' => 0, 'reason' => $reason];

        $columns = $this->columns($text);
        $productId = $productIds[$this->key((string) array_shift($columns))] ?? null;
        // Names or units may come along, but two numbers (a price?) are never guessed.
        $quantities = array_values(array_filter(array_map($this->quantity(...), $columns), is_int(...)));

        if (count($quantities) !== 1) {
            return $fail(match (true) {
                $productId === null => 'Escribe el SKU y la cantidad.',
                $quantities === [] => 'Falta la cantidad.',
                default => 'Deja solo el SKU y la cantidad.',
            });
        }

        $qty = $quantities[0];

        return match (true) {
            $productId === null => $fail('No encontramos este SKU en el catálogo.'),
            $qty < 1 || $qty > self::MAX_QTY => $fail('La cantidad debe estar entre 1 y 10.000.'),
            default => ['product_id' => $productId, 'qty' => $qty, 'reason' => null],
        };
    }

    /** @return list<string> */
    private function columns(string $text): array
    {
        if (str_contains($text, "\t")) {
            return array_map(trim(...), explode("\t", $text));
        }

        $columns = [];

        foreach ((array) preg_split('/[\s;]+/u', $text) as $part) {
            $columns = [...$columns, ...(preg_match(self::THOUSANDS, (string) $part) === 1 ? [(string) $part] : explode(',', (string) $part))];
        }

        return array_values(array_filter($columns, fn (string $column): bool => $column !== ''));
    }

    private function quantity(string $column): ?int
    {
        $number = preg_match(self::THOUSANDS, $column) === 1 ? str_replace(['.', ','], '', $column) : $column;

        return preg_match('/^x?(\d{1,9})$/i', $number, $match) === 1 ? (int) $match[1] : null;
    }

    private function add(Product $product, int $qty, int $inCart): ?string
    {
        if (! SalePrice::isSet($product, Auth::user()?->distributor?->tier)) {
            return 'Consulta el precio con tu asesor.';
        }

        try {
            $this->cart->add($product, $qty, 'unidad');

            return null;
        } catch (DomainException) {
            $available = max(0, (int) floor((float) $product->available_stock));

            return match (true) {
                $available === 0 => 'Agotado por ahora.',
                $inCart > 0 => 'Hay '.number_format($available, 0, ',', '.').' disponibles y ya tienes '.number_format($inCart, 0, ',', '.').' en el carrito.',
                default => 'Solo hay '.number_format($available, 0, ',', '.').' disponibles.',
            };
        }
    }

    /**
     * Capitals, dashes and dots do not matter: "el06" is EL-06. A SKU that would
     * be confused with another one that way maps to null and is not guessed.
     *
     * @return array<string, int|null>
     */
    private function productIdsBySku(): array
    {
        $ids = [];

        foreach (Product::active()->pluck('sku', 'id') as $id => $sku) {
            $key = $this->key((string) $sku);
            $ids[$key] = array_key_exists($key, $ids) ? null : (int) $id;
        }

        return $ids;
    }

    private function key(string $sku): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtoupper($sku));
    }
}
