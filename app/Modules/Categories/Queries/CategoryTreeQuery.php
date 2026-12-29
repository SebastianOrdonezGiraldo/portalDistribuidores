<?php

namespace App\Modules\Categories\Queries;

use App\Modules\Categories\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class CategoryTreeQuery
{
    private const CATALOG_TREE_CACHE_KEY = 'catalog_category_tree';

    private const CATALOG_TREE_CACHE_TTL_SECONDS = 3600;

    /**
     * Top categories with their subcategories in "children", in the order buyers see.
     * With $activeOnly, a hidden category also takes its subcategories out.
     *
     * @return Collection<int, Category>
     */
    public function execute(bool $activeOnly = true): Collection
    {
        if (! $activeOnly) {
            return $this->buildTree(false);
        }

        return Cache::remember(
            self::CATALOG_TREE_CACHE_KEY,
            self::CATALOG_TREE_CACHE_TTL_SECONDS,
            fn () => $this->buildTree(true)
        );
    }

    /**
     * The same tree as a list: each category followed by its subcategories.
     *
     * @param  Collection<int, Category>  $nodes
     * @return Collection<int, Category>
     */
    public static function flatten(Collection $nodes): Collection
    {
        return $nodes->toBase()->flatMap(fn (Category $category): array => [$category, ...self::flatten($category->children)->all()])->values();
    }

    public static function forgetCatalogCache(): void
    {
        Cache::forget(self::CATALOG_TREE_CACHE_KEY);
    }

    /** @return Collection<int, Category> */
    private function buildTree(bool $activeOnly): Collection
    {
        $byParent = Category::query()
            ->withCount('products')
            ->when($activeOnly, fn ($query) => $query->active(), fn ($query) => $query->with('synonyms'))
            ->inMenuOrder()
            ->get()
            ->groupBy(fn (Category $category): int => (int) $category->parent_id);

        $nodesOf = function (int $parentId, int $depth) use (&$nodesOf, $byParent): Collection {
            return $byParent->get($parentId, collect())->each(function (Category $category) use (&$nodesOf, $depth): void {
                $category->setAttribute('depth', $depth);
                $category->setRelation('children', $nodesOf($category->id, $depth + 1));
            })->values();
        };

        return $nodesOf(0, 0);
    }
}
