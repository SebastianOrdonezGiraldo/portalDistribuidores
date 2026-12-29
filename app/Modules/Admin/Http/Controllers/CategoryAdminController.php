<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Categories\Actions\MoveCategoryAction;
use App\Modules\Categories\Actions\SaveCategoryAction;
use App\Modules\Categories\Http\Requests\CategoryRequest;
use App\Modules\Categories\Models\Category;
use App\Modules\Categories\Queries\CategoryDescendantsQuery;
use App\Modules\Categories\Queries\CategoryTreeQuery;
use App\Modules\Shared\Support\TextNormalizer;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryAdminController extends Controller
{
    private const TABS = ['all', 'visible', 'hidden', 'empty'];

    public function __construct(
        private readonly CategoryTreeQuery $treeQuery,
    ) {}

    /**
     * Listar categorias.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @queryParam q string Busqueda por nombre o sinonimo. Example: cardiologia
     * @queryParam show string visible, hidden o empty (sin productos). Example: visible
     *
     * @response 200 {"content":"Vista HTML de categorias"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Filtros invalidos"}
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Category::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'show' => ['nullable', 'string', Rule::in(self::TABS)],
        ]);
        $words = TextNormalizer::tokenize($filters['q'] ?? null);
        $show = $filters['show'] ?? 'all';

        $all = $this->list();
        $isInTab = fn (Category $category, string $tab): bool => match ($tab) {
            'visible' => $category->getAttribute('in_menu'),
            'hidden' => ! $category->getAttribute('in_menu'),
            'empty' => $category->products_count === 0 && $category->children->isEmpty(),
            default => true,
        };

        return view('admin.categories.index', [
            'categories' => $all->filter(fn (Category $category): bool => $isInTab($category, $show) && $this->matches($category, $words))->values(),
            'tabs' => collect(self::TABS)->mapWithKeys(fn (string $tab): array => [$tab => $all->filter(fn (Category $category): bool => $isInTab($category, $tab))->count()])->all(),
            'show' => $show,
            'q' => $filters['q'] ?? null,
            // Places only make sense with every category on screen.
            'canMove' => $show === 'all' && $words === [],
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Category::class);

        return view('admin.categories.form', [
            'category' => new Category(['is_active' => true]),
            'parents' => $this->list(),
            'synonyms' => '',
        ]);
    }

    /**
     * Crear categoria.
     *
     * Queda de ultima entre las de su nivel.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @response 302 {"redirect":"admin.categories.index"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function store(CategoryRequest $request, SaveCategoryAction $action): RedirectResponse
    {
        $this->authorize('create', Category::class);

        $category = $action->execute(new Category, $request->category(), $request->synonyms());
        $place = $category->parent_id === null ? 'al final de la lista' : "al final de {$category->parent?->name}";

        return redirect()->route('admin.categories.index')->with('status', "{$category->name} quedó {$place}. Muévela con las flechas.");
    }

    public function edit(Category $category, CategoryDescendantsQuery $descendants): View
    {
        $this->authorize('update', $category);

        $list = $this->list();

        return view('admin.categories.form', [
            'category' => $list->firstWhere('id', $category->id),
            'parents' => $list->whereNotIn('id', $descendants->execute($category->id)),
            'synonyms' => $category->synonyms()->orderBy('id')->pluck('term')->implode(', '),
        ]);
    }

    /**
     * Actualizar categoria.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam category integer required ID de categoria. Example: 3
     *
     * @response 302 {"redirect":"admin.categories.edit"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Categoria no encontrada"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function update(CategoryRequest $request, Category $category, SaveCategoryAction $action): RedirectResponse
    {
        $this->authorize('update', $category);

        $action->execute($category, $request->category(), $request->synonyms());

        return redirect()->route('admin.categories.edit', $category)->with('status', 'Cambios guardados.');
    }

    /**
     * Mover categoria.
     *
     * Cambia su lugar entre las de su mismo nivel.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam category integer required ID de categoria. Example: 3
     *
     * @bodyParam direction string required up, down, first o last. Example: up
     *
     * @response 200 {"position":2,"total":20}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function move(Request $request, Category $category, MoveCategoryAction $action): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $category);

        $place = $action->execute($category, $request->validate([
            'direction' => ['required', 'string', Rule::in(MoveCategoryAction::DIRECTIONS)],
        ])['direction']);

        return $request->expectsJson()
            ? response()->json($place)
            : back()->with('status', "{$category->name} quedó en el lugar {$place['position']} de {$place['total']}.");
    }

    /**
     * Mostrar u ocultar categoria.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam category integer required ID de categoria. Example: 3
     *
     * @bodyParam is_active boolean required Si aparece en el menu de la tienda. Example: false
     *
     * @response 302 {"redirect":"back"}
     * @response 403 {"message":"No autorizado"}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function setStatus(Request $request, Category $category): RedirectResponse
    {
        $this->authorize('update', $category);

        $isActive = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $category->update(['is_active' => $isActive]);
        CategoryTreeQuery::forgetCatalogCache();

        if (! $isActive) {
            return back()->with('status', "{$category->name} ya no aparece en el menú de la tienda.");
        }

        return $this->list()->firstWhere('id', $category->id)?->getAttribute('in_menu')
            ? back()->with('status', "{$category->name} ya aparece en el menú de la tienda.")
            : back()->with('warning', "{$category->name} aparecerá en el menú cuando muestres también la categoría en la que está.");
    }

    /**
     * Eliminar categoria.
     *
     * Solo las que no tienen productos ni subcategorias.
     *
     * @group Admin
     *
     * @authenticated
     *
     * @urlParam category integer required ID de categoria. Example: 3
     *
     * @response 302 {"redirect":"admin.categories.index|back"}
     * @response 403 {"message":"No autorizado"}
     * @response 404 {"message":"Categoria no encontrada"}
     */
    public function destroy(Category $category): RedirectResponse
    {
        $this->authorize('delete', $category);

        $products = $category->products()->count();
        $children = $category->children()->count();

        if ($products + $children > 0) {
            $content = collect([
                $products > 0 ? $products.' '.Str::plural('producto', $products) : null,
                $children > 0 ? $children.' '.Str::plural('subcategoría', $children) : null,
            ])->filter()->implode(' y ');

            return back()->with('error', "{$category->name} tiene {$content}. Pásalos a otra categoría antes de eliminarla, o mejor ocúltala.");
        }

        try {
            $category->delete();
        } catch (QueryException $exception) {
            // A product arrived in the meantime.
            if (in_array((string) ($exception->errorInfo[0] ?? ''), ['23001', '23503'], true)) {
                return back()->with('error', "{$category->name} ya tiene productos y no se puede eliminar.");
            }

            throw $exception;
        }

        CategoryTreeQuery::forgetCatalogCache();

        return redirect()->route('admin.categories.index')->with('status', "{$category->name} se eliminó.");
    }

    /**
     * Every category in menu order, with what the screens need to know about its place:
     * in_menu (false also when the one above is hidden), parent_name, is_first and is_last.
     *
     * @return Collection<int, Category>
     */
    private function list(): Collection
    {
        $prepare = function (Collection $siblings, ?Category $parent) use (&$prepare): void {
            $siblings->each(function (Category $category, int $index) use ($siblings, $parent, &$prepare): void {
                $category->setAttribute('in_menu', $category->is_active && ($parent === null || $parent->getAttribute('in_menu')));
                $category->setAttribute('parent_name', $parent?->name);
                $category->setAttribute('is_first', $index === 0);
                $category->setAttribute('is_last', $index === $siblings->count() - 1);
                $prepare($category->children, $category);
            });
        };

        $tree = $this->treeQuery->execute(activeOnly: false);
        $prepare($tree, null);

        return CategoryTreeQuery::flatten($tree);
    }

    /**
     * Every word must be in the name or in a synonym.
     *
     * @param  list<string>  $words
     */
    private function matches(Category $category, array $words): bool
    {
        $text = TextNormalizer::normalize($category->name.' '.$category->synonyms->pluck('term')->implode(' '));

        foreach ($words as $word) {
            if (! str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }
}
