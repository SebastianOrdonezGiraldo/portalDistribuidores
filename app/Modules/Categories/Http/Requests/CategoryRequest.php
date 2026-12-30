<?php

namespace App\Modules\Categories\Http\Requests;

use App\Modules\Categories\Models\Category;
use App\Modules\Categories\Queries\CategoryDescendantsQuery;
use App\Modules\Shared\Support\TextNormalizer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class CategoryRequest extends FormRequest
{
    private const SYNONYM_MAX_LENGTH = 120;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parent_id' => ['bail', 'nullable', 'integer', 'exists:categories,id', $this->outsideItself(...)],
            'name' => ['bail', 'required', 'string', 'max:120', $this->unusedName(...)],
            'is_active' => ['sometimes', 'required', 'boolean'],
            'synonyms' => ['bail', 'nullable', 'string', 'max:3000', $this->shortSynonyms(...)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.required' => 'Escribe el nombre de la categoría.'];
    }

    public function bodyParameters(): array
    {
        return [
            'parent_id' => [
                'description' => 'ID de la categoria principal. Se omite para las principales; no puede ser ella misma ni una de sus subcategorias.',
                'example' => 1,
            ],
            'name' => [
                'description' => 'Nombre visible de la categoria. No se puede repetir.',
                'example' => 'Insumos medicos',
            ],
            'is_active' => [
                'description' => 'Indica si la categoria aparece en el menu de la tienda.',
                'example' => true,
            ],
            'synonyms' => [
                'description' => 'Otras formas de buscarla, separadas por coma o una por linea.',
                'example' => 'material medico, suministros',
            ],
        ];
    }

    /** @return array{name: string, parent_id: ?int, is_active: bool} */
    public function category(): array
    {
        return [
            'name' => Str::squish($this->validated('name')),
            'parent_id' => $this->integer('parent_id') ?: null,
            'is_active' => $this->boolean('is_active', $this->current()->is_active ?? true),
        ];
    }

    /** @return list<string> */
    public function synonyms(): array
    {
        return array_values(collect($this->splitSynonyms((string) $this->validated('synonyms')))
            ->map(fn (string $term): string => rtrim(Str::lower(Str::squish($term)), '. '))
            ->filter()
            ->unique()
            ->all());
    }

    private function current(): ?Category
    {
        $category = $this->route('category');

        return $category instanceof Category ? $category : null;
    }

    private function outsideItself(string $attribute, mixed $value, Closure $fail): void
    {
        $category = $this->current();

        if ($category !== null && in_array((int) $value, app(CategoryDescendantsQuery::class)->execute($category->id), true)) {
            $fail('Una categoría no puede ir dentro de sí misma ni de sus subcategorías.');
        }
    }

    /** Product lists and the CSV import tell categories apart by name. */
    private function unusedName(string $attribute, mixed $value, Closure $fail): void
    {
        $name = TextNormalizer::normalize((string) $value);
        $category = $this->current();

        // An old repeated name must not block other changes.
        if ($category !== null && TextNormalizer::normalize($category->name) === $name) {
            return;
        }

        $repeated = Category::query()->pluck('name')->first(fn (string $other): bool => TextNormalizer::normalize($other) === $name);

        if ($repeated !== null) {
            $fail("Ya existe la categoría «{$repeated}».");
        }
    }

    private function shortSynonyms(string $attribute, mixed $value, Closure $fail): void
    {
        foreach ($this->splitSynonyms((string) $value) as $term) {
            if (mb_strlen(trim($term)) > self::SYNONYM_MAX_LENGTH) {
                $fail('Hay un sinónimo muy largo: «'.Str::limit(trim($term), 40).'». Sepáralos con comas.');

                return;
            }
        }
    }

    /** @return list<string> */
    private function splitSynonyms(string $value): array
    {
        return preg_split('/[,;\r\n]+/', $value) ?: [];
    }
}
