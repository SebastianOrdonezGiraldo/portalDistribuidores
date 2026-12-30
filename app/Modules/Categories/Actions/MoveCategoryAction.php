<?php

namespace App\Modules\Categories\Actions;

use App\Modules\Categories\Models\Category;
use App\Modules\Categories\Queries\CategoryTreeQuery;
use Illuminate\Support\Facades\DB;

/**
 * Changes the place of a category among its siblings, and leaves them numbered 1, 2, 3…
 */
class MoveCategoryAction
{
    public const DIRECTIONS = ['up', 'down', 'first', 'last'];

    /** @return array{position: int, total: int} */
    public function execute(Category $category, string $direction): array
    {
        $result = DB::transaction(function () use ($category, $direction): array {
            $siblings = Category::query()
                ->where('parent_id', $category->parent_id)
                ->inMenuOrder()
                ->lockForUpdate()
                ->pluck('sort_order', 'id');

            $ids = $siblings->keys()->all();
            $from = (int) array_search($category->id, $ids, true);
            $last = count($ids) - 1;
            $to = match ($direction) {
                'up' => max(0, $from - 1),
                'down' => min($last, $from + 1),
                'first' => 0,
                default => $last,
            };

            array_splice($ids, $from, 1);
            array_splice($ids, $to, 0, [$category->id]);

            foreach ($ids as $index => $id) {
                if ((int) $siblings[$id] !== $index + 1) {
                    // Not an edit of the category: updated_at stays as it was.
                    Category::query()->toBase()->where('id', $id)->update(['sort_order' => $index + 1]);
                }
            }

            return ['position' => $to + 1, 'total' => $last + 1];
        });

        CategoryTreeQuery::forgetCatalogCache();

        return $result;
    }
}
