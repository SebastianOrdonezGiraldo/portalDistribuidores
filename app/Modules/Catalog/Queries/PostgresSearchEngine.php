<?php

namespace App\Modules\Catalog\Queries;

use App\Http\Middleware\AddServerTiming;
use App\Modules\Catalog\Models\Product;
use App\Modules\Categories\Queries\CategoryDescendantsQuery;
use App\Modules\Shared\Contracts\SearchEngineInterface;
use App\Modules\Shared\Support\TextNormalizer;
use App\Modules\Shared\ValueObjects\ProductSearchQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Normalizer;

/**
 * Catalog search implementation backed by SQL filtering and PHP ranking.
 *
 * PostgreSQL receives the broad candidate filter, using unaccent(lower(...))
 * when available. The business ranking stays in PHP so weights for product
 * name, SKU, brand, category, synonyms, description and stock can be tuned without a
 * separate search service.
 */
class PostgresSearchEngine implements SearchEngineInterface
{
    private const SCORE_NAME_EXACT = 500;

    private const SCORE_NAME_STRONG = 380;

    private const SCORE_BRAND_EXACT = 340;

    private const SCORE_BRAND_STRONG = 280;

    private const SCORE_CATEGORY_EXACT = 260;

    private const SCORE_CATEGORY_STRONG = 200;

    private const SCORE_SYNONYM_EXACT = 120;

    private const SCORE_SYNONYM_TOKEN = 80;

    private const SCORE_DESCRIPTION = 20;

    /** Above any sum of the other scores: typing a full code must open with it. */
    private const SCORE_SKU_EXACT = 5000;

    private const SCORE_SKU_PREFIX = 300;

    private const SCORE_SKU_PARTIAL = 100;

    /** One character would match almost every code. */
    private const SKU_MIN_LENGTH = 2;

    private const STRONG_MATCH_MIN_TOKENS = 2;

    /** Buyers write "pistola para masaje" where the synonym says "pistolas de masaje". */
    private const LINKING_WORDS = ['a', 'al', 'con', 'de', 'del', 'el', 'en', 'la', 'las', 'los', 'para', 'por', 'y'];

    public function __construct(
        private readonly CategoryDescendantsQuery $categoryDescendantsQuery,
    ) {}

    /**
     * Search active products with optional category filtering and stable pagination.
     */
    public function search(ProductSearchQuery $query): LengthAwarePaginator
    {
        $searchStartedAt = microtime(true);
        $normalizedTerm = $query->normalizedTerm();

        if ($normalizedTerm === '') {
            $dbStartedAt = microtime(true);
            $paginator = $this
                ->applySort($this->baseQuery($query), $query)
                ->with(['category', 'primaryPhoto', 'photos', 'variantAttribute', 'variants.attributeValue'])
                ->paginate($query->perPage, ['products.*'], 'page', $query->page);
            $paginator->appends($this->safePaginationQuery($query));
            $this->recordTiming('catalog_db', (microtime(true) - $dbStartedAt) * 1000, 'Catalog DB query');
            $this->recordTiming('catalog_search', (microtime(true) - $searchStartedAt) * 1000, 'Catalog search total');

            return $paginator;
        }

        // Pre-filtrar en SQL con las mismas reglas de elegibilidad que scoreMatch(),
        // para no cargar productos que el ranking en PHP descartaría.
        // El scoring detallado (pesos, strong-match, etc.) se mantiene en PHP
        // pero solo se ejecuta sobre este subconjunto reducido de candidatos.
        $candidatesStartedAt = microtime(true);
        $candidates = $this
            ->baseQuery($query)
            ->leftJoin('categories as _fcat', 'products.category_id', '=', '_fcat.id')
            ->where(fn (Builder $q) => $this->applyCandidateFilter($q, $query->tokens(), $this->compactSku($normalizedTerm)))
            ->select('products.*')
            // Para ranking solo se requiere categoria/sinonimos.
            // Las relaciones pesadas (fotos/variantes) se cargan solo para la pagina actual.
            ->with(['category.synonyms'])
            ->get();
        $this->recordTiming('catalog_candidates', (microtime(true) - $candidatesStartedAt) * 1000, 'Search candidates query');

        $rankStartedAt = microtime(true);
        $ranked = $this->rank($candidates, $query);
        $this->recordTiming('catalog_rank', (microtime(true) - $rankStartedAt) * 1000, 'In-memory ranking');

        $total = $ranked->count();
        $offset = ($query->page - 1) * $query->perPage;
        $hydrateStartedAt = microtime(true);
        $items = $this->hydratePageItems(
            $ranked->slice($offset, $query->perPage)->values()
        );
        $this->recordTiming('catalog_hydrate', (microtime(true) - $hydrateStartedAt) * 1000, 'Hydrate current page');

        $paginator = new Paginator(
            $items,
            $total,
            $query->perPage,
            $query->page,
            ['path' => route('catalog.index'), 'query' => $this->safePaginationQuery($query)],
        );

        $this->recordTiming('catalog_search', (microtime(true) - $searchStartedAt) * 1000, 'Catalog search total');

        return $paginator;
    }

    /**
     * Load heavy display relations only for the current ranked page.
     *
     * @param  Collection<int, Product>  $items
     * @return Collection<int, Product>
     */
    private function hydratePageItems(Collection $items): Collection
    {
        if ($items->isEmpty()) {
            return collect();
        }

        $ids = $items->pluck('id')->values();

        $productsById = Product::query()
            ->whereIn('id', $ids->all())
            ->with(['category', 'primaryPhoto', 'photos', 'variantAttribute', 'variants.attributeValue'])
            ->get()
            ->keyBy('id');

        return $ids
            ->map(static fn ($id) => $productsById->get($id))
            ->filter()
            ->values();
    }

    /**
     * Base active-product query shared by empty and term-based searches.
     */
    private function baseQuery(ProductSearchQuery $query): Builder
    {
        return Product::query()
            ->where('products.is_active', true)
            ->when($query->categoryId !== null, function (Builder $builder) use ($query): void {
                if ($query->includeChildren) {
                    $categoryIds = $this->categoryDescendantsQuery->execute($query->categoryId);
                    $builder->whereIn('products.category_id', $categoryIds);

                    return;
                }

                $builder->where('products.category_id', $query->categoryId);
            });
    }

    /**
     * Restrict candidates to products scoreMatch() can accept: a single token
     * may appear in any searchable field, while several tokens must all appear
     * in the name, the brand, the category name or one of its synonyms. The SKU is matched against the
     * whole term, ignoring hyphens and spaces ("ac 03" finds "AC-03").
     *
     * @param  list<string>  $tokens
     */
    private function applyCandidateFilter(Builder $builder, array $tokens, string $sku): void
    {
        if (mb_strlen($sku) >= self::SKU_MIN_LENGTH) {
            $builder->orWhereRaw(
                $this->likeExpr("replace(replace(coalesce(products.sku, ''), '-', ''), ' ', '')"),
                [$this->likePattern($sku)],
            );
        }

        if (count($tokens) >= self::STRONG_MATCH_MIN_TOKENS) {
            foreach (['products.name', "coalesce(products.brand, '')", "coalesce(_fcat.name, '')"] as $column) {
                $builder->orWhere(function (Builder $q) use ($column, $tokens): void {
                    foreach ($tokens as $token) {
                        $q->whereRaw($this->likeExpr($column), [$this->likePattern($token)]);
                    }
                });
            }

            $words = $this->synonymWords($tokens);

            if ($words !== []) {
                $builder->orWhereExists(function ($q) use ($words): void {
                    $q->selectRaw('1')
                        ->from('category_synonyms as _fsyn')
                        ->whereColumn('_fsyn.category_id', 'products.category_id');

                    foreach ($words as $word) {
                        $q->whereRaw($this->likeExpr('_fsyn.term'), [$this->likePattern($word)]);
                    }
                });
            }

            return;
        }

        $pattern = $this->likePattern($tokens[0]);

        $builder
            ->orWhereRaw($this->likeExpr('products.name'), [$pattern])
            ->orWhereRaw($this->likeExpr("coalesce(products.brand, '')"), [$pattern])
            ->orWhereRaw($this->likeExpr("coalesce(products.description, '')"), [$pattern])
            ->orWhereRaw($this->likeExpr("coalesce(_fcat.name, '')"), [$pattern])
            ->orWhereExists(function ($q) use ($pattern): void {
                $q->selectRaw('1')
                    ->from('category_synonyms as _fsyn')
                    ->whereColumn('_fsyn.category_id', 'products.category_id')
                    ->whereRaw($this->likeExpr('_fsyn.term'), [$pattern]);
            });
    }

    private function likeExpr(string $column): string
    {
        // Not a backslash: PDO's pgsql placeholder parser reads '\' as an
        // escaped quote and loses track of the following bindings.
        return $this->ciExpr($column)." LIKE ? ESCAPE '!'";
    }

    /**
     * Build a literal "contains" pattern: user input must not act as a LIKE
     * wildcard, and on PostgreSQL accents are stripped as unaccent() does so
     * the SQL filter never rejects a product the PHP ranking would accept.
     */
    private function likePattern(string $token): string
    {
        if (DB::getDriverName() === 'pgsql' && class_exists(Normalizer::class)) {
            $decomposed = Normalizer::normalize($token, Normalizer::FORM_D);
            $token = is_string($decomposed)
                ? (preg_replace('/\p{Mn}+/u', '', $decomposed) ?? $token)
                : $token;
        }

        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $token).'%';
    }

    /**
     * Apply the local score model to already-prefiltered products.
     */
    private function rank(Collection $products, ProductSearchQuery $query): Collection
    {
        $term = $query->normalizedTerm();
        $tokens = $query->tokens();
        $requiresStrongMatch = count($tokens) >= self::STRONG_MATCH_MIN_TOKENS;

        return $products
            ->map(function (Product $product) use ($term, $tokens, $requiresStrongMatch) {
                $name = TextNormalizer::normalize($product->name);
                $brand = TextNormalizer::normalize($product->brand);
                $category = TextNormalizer::normalize($product->category?->name);
                $synonyms = $this->normalizedSynonyms($product);
                $description = TextNormalizer::normalize($product->description);

                $score = $term === ''
                    ? 1
                    : $this->scoreSku((string) $product->sku, $term)
                        + $this->scoreMatch($name, $brand, $category, $synonyms, $description, $term, $tokens, $requiresStrongMatch);

                return ['product' => $product, 'score' => $score, 'name' => $name];
            })
            ->filter(fn (array $row) => $row['score'] > 0)
            ->pipe(fn (Collection $rows) => $this->sortRankedRows($rows, $query))
            ->values()
            ->map(fn (array $row) => $row['product']);
    }

    private function scoreSku(string $sku, string $term): int
    {
        $sku = $this->compactSku(TextNormalizer::normalize($sku));
        $term = $this->compactSku($term);

        return match (true) {
            mb_strlen($term) < self::SKU_MIN_LENGTH => 0,
            $sku === $term => self::SCORE_SKU_EXACT,
            str_starts_with($sku, $term) => self::SCORE_SKU_PREFIX,
            str_contains($sku, $term) => self::SCORE_SKU_PARTIAL,
            default => 0,
        };
    }

    private function compactSku(string $value): string
    {
        return str_replace(['-', ' '], '', $value);
    }

    /**
     * Score one product against the normalized term and token set.
     *
     * @param  list<string>  $synonyms
     * @param  list<string>  $tokens
     */
    private function scoreMatch(
        string $name,
        string $brand,
        string $category,
        array $synonyms,
        string $description,
        string $term,
        array $tokens,
        bool $requiresStrongMatch,
    ): int {
        $strongName = $this->containsAllTokens($name, $tokens);
        $strongBrand = $this->containsAllTokens($brand, $tokens);
        $strongCategory = $this->containsAllTokens($category, $tokens);

        $strongSynonym = $this->anySynonymHas($synonyms, $this->synonymWords($tokens));

        if ($requiresStrongMatch && ! ($strongName || $strongBrand || $strongCategory || $strongSynonym)) {
            return 0;
        }

        $token = $tokens[0] ?? $term;
        $nameMatch = str_contains($name, $token) || str_contains($name, $term);
        $brandMatch = str_contains($brand, $token) || str_contains($brand, $term);
        $categoryMatch = str_contains($category, $token) || str_contains($category, $term);
        $synonymsMatch = $strongSynonym || $this->anySynonymHas($synonyms, [$token]);
        $descriptionMatch = str_contains($description, $token) || str_contains($description, $term);

        if (! ($nameMatch || $brandMatch || $categoryMatch || $synonymsMatch || $descriptionMatch)) {
            return 0;
        }

        $score = 0;
        $score += str_contains($name, $term) ? self::SCORE_NAME_EXACT : 0;
        $score += $strongName ? self::SCORE_NAME_STRONG : 0;
        $score += str_contains($brand, $term) ? self::SCORE_BRAND_EXACT : 0;
        $score += $strongBrand ? self::SCORE_BRAND_STRONG : 0;
        $score += str_contains($category, $term) ? self::SCORE_CATEGORY_EXACT : 0;
        $score += $strongCategory ? self::SCORE_CATEGORY_STRONG : 0;
        $score += $this->anySynonymHas($synonyms, [$term]) ? self::SCORE_SYNONYM_EXACT : 0;
        $score += $synonymsMatch ? self::SCORE_SYNONYM_TOKEN : 0;
        $score += $descriptionMatch ? self::SCORE_DESCRIPTION : 0;

        return $score;
    }

    /** @return list<string> */
    private function normalizedSynonyms(Product $product): array
    {
        return array_values($product->category?->synonyms->map(fn ($synonym): string => TextNormalizer::normalize($synonym->term))->all() ?? []);
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string>
     */
    private function synonymWords(array $tokens): array
    {
        return array_values(array_diff($tokens, self::LINKING_WORDS));
    }

    /**
     * The words must be in the same synonym: spread over several they would match almost any search.
     *
     * @param  list<string>  $synonyms
     * @param  list<string>  $words
     */
    private function anySynonymHas(array $synonyms, array $words): bool
    {
        foreach ($synonyms as $synonym) {
            if ($this->containsAllTokens($synonym, $words)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retorna una expresión SQL case-insensitive y accent-insensitive.
     * En PostgreSQL usa unaccent() (requiere la extensión habilitada).
     * En otros drivers (ej. SQLite en tests) usa lower() como fallback.
     */
    private function ciExpr(string $column): string
    {
        if (DB::getDriverName() === 'pgsql') {
            return "unaccent(lower({$column}))";
        }

        return "lower({$column})";
    }

    /**
     * @param  list<string>  $tokens
     */
    private function containsAllTokens(string $haystack, array $tokens): bool
    {
        if ($tokens === []) {
            return false;
        }

        foreach ($tokens as $token) {
            if (! str_contains($haystack, $token)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Apply SQL ordering for searches that do not need local relevance ranking.
     */
    private function applySort(Builder $builder, ProductSearchQuery $query): Builder
    {
        return match ($query->sort) {
            ProductSearchQuery::SORT_NAME_ASC => $builder
                ->orderBy('products.name')
                ->orderBy('products.id'),
            ProductSearchQuery::SORT_NAME_DESC => $builder
                ->orderByDesc('products.name')
                ->orderByDesc('products.id'),
            ProductSearchQuery::SORT_STOCK_DESC => $builder
                ->orderByRaw('CASE WHEN products.stock IS NULL THEN 1 ELSE 0 END')
                ->orderByRaw('(products.stock - products.reserved_stock) DESC')
                ->orderBy('products.name')
                ->orderBy('products.id'),
            default => $builder
                ->orderByRaw($this->inStockFirstOrderExpression())
                ->orderBy('products.name')
                ->orderBy('products.id'),
        };
    }

    /**
     * Apply in-memory ordering after relevance scoring.
     *
     * Sort keys are computed once per row. Collection::sortBy() would call
     * closures as two-argument comparators, not as key extractors.
     */
    private function sortRankedRows(Collection $rows, ProductSearchQuery $query): Collection
    {
        $direction = $query->sort === ProductSearchQuery::SORT_NAME_DESC ? -1 : 1;
        $keyed = $rows
            ->map(fn (array $row): array => $row + ['keys' => $this->sortKeys($row, $query)])
            ->all();

        usort($keyed, static function (array $a, array $b) use ($direction): int {
            foreach ($a['keys'] as $index => $key) {
                $other = $b['keys'][$index];
                $result = is_string($key) ? strcmp($key, $other) : $key <=> $other;

                if ($result !== 0) {
                    return $result * $direction;
                }
            }

            return 0;
        });

        return collect($keyed);
    }

    /**
     * Ascending sort keys for one ranked row, ending with the id for stable pages.
     *
     * @param  array{product: Product, score: int, name: string}  $row
     * @return list<int|float|string>
     */
    private function sortKeys(array $row, ProductSearchQuery $query): array
    {
        $product = $row['product'];
        $id = (int) $product->id;

        return match ($query->sort) {
            ProductSearchQuery::SORT_NAME_ASC,
            ProductSearchQuery::SORT_NAME_DESC => [$row['name'], $id],
            ProductSearchQuery::SORT_STOCK_DESC => [
                $this->stockNullSortValue($product),
                -$this->stockSortValue($product),
                $row['name'],
                $id,
            ],
            default => [-$row['score'], $this->inStockSortValue($product), $row['name'], $id],
        };
    }

    private function recordTiming(string $name, float $durationMs, string $description): void
    {
        $request = request();

        if (! $request instanceof Request) {
            return;
        }

        AddServerTiming::addMetric($request, $name, $durationMs, $description);
    }

    private function inStockSortValue(Product $product): int
    {
        return is_numeric($product->available_stock) && (float) $product->available_stock > 0.0 ? 0 : 1;
    }

    private function stockNullSortValue(Product $product): int
    {
        return is_numeric($product->available_stock) ? 0 : 1;
    }

    private function stockSortValue(Product $product): float
    {
        return is_numeric($product->available_stock) ? (float) $product->available_stock : -1.0;
    }

    private function inStockFirstOrderExpression(): string
    {
        return 'CASE WHEN (products.stock - products.reserved_stock) > 0 THEN 0 ELSE 1 END';
    }

    /**
     * @return array<string, int|string>
     */
    private function safePaginationQuery(ProductSearchQuery $query): array
    {
        $params = [];

        if (filled($query->term)) {
            $params['term'] = $query->term;
        }

        if ($query->categoryId !== null) {
            $params['category_id'] = $query->categoryId;
        }

        if (! $query->includeChildren) {
            $params['include_children'] = 0;
        }

        if ($query->sort !== ProductSearchQuery::SORT_RELEVANCE) {
            $params['sort'] = $query->sort;
        }

        if ($query->perPage !== 20) {
            $params['per_page'] = $query->perPage;
        }

        return $params;
    }
}
