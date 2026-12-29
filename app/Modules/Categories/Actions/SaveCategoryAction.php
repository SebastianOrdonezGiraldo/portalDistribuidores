<?php

namespace App\Modules\Categories\Actions;

use App\Modules\Categories\Models\Category;
use App\Modules\Categories\Queries\CategoryTreeQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates or updates a category with its synonyms. New and relocated ones go last among their siblings.
 */
class SaveCategoryAction
{
    /**
     * @param  array{name: string, parent_id: ?int, is_active: bool}  $data
     * @param  list<string>  $synonyms
     */
    public function execute(Category $category, array $data, array $synonyms): Category
    {
        DB::transaction(function () use ($category, $data, $synonyms): void {
            $category->fill($data);

            if (! $category->exists) {
                $category->slug = $this->freeSlug($data['name']);
            }

            if (! $category->exists || $category->isDirty('parent_id')) {
                $category->sort_order = 1 + (int) Category::query()->where('parent_id', $data['parent_id'])->max('sort_order');
            }

            $category->save();
            $category->synonyms()->whereNotIn('term', $synonyms)->delete();

            foreach ($synonyms as $term) {
                $category->synonyms()->firstOrCreate(['term' => $term]);
            }
        });

        CategoryTreeQuery::forgetCatalogCache();

        return $category;
    }

    private function freeSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'categoria';
        $slug = $base;

        for ($number = 2; Category::query()->where('slug', $slug)->exists(); $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }
}
