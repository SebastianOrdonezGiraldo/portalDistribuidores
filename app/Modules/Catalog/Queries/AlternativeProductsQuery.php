<?php

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Models\Product;
use App\Modules\Shared\Support\TextNormalizer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Products a buyer could order instead of this one: same category, in stock and
 * of the same kind according to the name ("PELOTA DE PUYAS AZUL" → other puyas).
 */
final class AlternativeProductsQuery
{
    /** Words that describe a product without saying what it is. */
    private const array IGNORED_WORDS = [
        'con', 'sin', 'para', 'por', 'del', 'las', 'los', 'una', 'uno', 'und', 'par', 'set', 'kit', 'tipo',
        'amarillo', 'amarilla', 'azul', 'beige', 'blanco', 'blanca', 'claro', 'dorado', 'dorada', 'gris',
        'morado', 'morada', 'naranja', 'negro', 'negra', 'oscuro', 'piel', 'plateado', 'rojo', 'roja',
        'rosado', 'rosada', 'verde', 'grande', 'mediano', 'mediana', 'pequeno', 'pequena', 'estandar',
        'standar', 'mini', 'ajustable', 'digital', 'electrico', 'electrica', 'portatil', 'profesional',
        'unidad', 'unidade', 'pieza', 'edicion', 'lb', 'cm', 'mts', 'plus', 'pro',
        // Shared by accessories and other kinds of product, not by substitutes.
        'hielo', 'soundcare', 'combocare',
    ];

    /**
     * @return list<int> Product ids, most similar first.
     */
    public function ids(Product $product): array
    {
        $words = $this->words($product->name);

        if ($product->category_id === null || $words === []) {
            return [];
        }

        $ranked = [];

        $candidates = Product::query()
            ->where('is_active', true)
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->where(fn (Builder $query) => $query
                ->whereRaw('stock - reserved_stock >= 1')
                ->orWhereHas('variants', fn (Builder $variants) => $variants
                    ->where('is_active', true)
                    ->whereRaw('stock - reserved_stock >= 1')))
            ->orderBy('name')
            ->orderBy('id')
            ->pluck('name', 'id');

        foreach ($candidates as $id => $name) {
            $candidateWords = $this->words((string) $name);
            $shared = count(array_intersect($words, $candidateWords));

            if ($shared > 0) {
                // Names open with the kind of product, so that word weighs more.
                $sameKind = $words[0] === $candidateWords[0] ? 3 : 0;
                $ranked[(int) $id] = $shared + $sameKind;
            }
        }

        arsort($ranked);

        return array_keys($ranked);
    }

    /**
     * @return list<string>
     */
    private function words(string $name): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', TextNormalizer::normalize($name)) ?: [];
        $words = array_map(static fn (string $word): string => rtrim($word, 's'), $words);

        return array_values(array_unique(array_filter(
            $words,
            static fn (string $word): bool => mb_strlen($word) >= 3
                && preg_match('/\d/', $word) !== 1
                && ! in_array($word, self::IGNORED_WORDS, true),
        )));
    }
}
