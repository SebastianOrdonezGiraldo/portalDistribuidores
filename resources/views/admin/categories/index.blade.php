{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\CategoryAdminController::index.
- Expects: $categories (list() rows: depth, in_menu, parent_name, is_first, is_last), $tabs (tab => count), $show, $q, $canMove.
- Owns: list of categories in the order of the store menu. With a search or a tab there are no arrows and each subcategory names its parent.
- Scripts: resources/js/admin/category-order.js moves the rows without reloading; without it each arrow is a normal form.
- Styles: resources/css/admin/categories.css.
--}}
<x-app-layout>
    @php
        $tabLabels = ['all' => 'Todas', 'visible' => 'Visibles', 'hidden' => 'Ocultas', 'empty' => 'Sin productos'];
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Categorías" subtitle="Aparecen en el menú de la tienda en este mismo orden.">
            <x-slot name="actions">
                <a href="{{ route('admin.categories.create') }}" class="btn btn-primary justify-center">Nueva categoría</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <nav class="order-tabs" aria-label="Filtrar categorías">
        @foreach($tabs as $tab => $count)
            @continue($count === 0 && $tab !== 'all' && $tab !== $show)
            <a href="{{ route('admin.categories.index', array_filter(['q' => $q, 'show' => $tab === 'all' ? null : $tab])) }}"
               class="btn {{ $tab === $show ? 'btn-primary' : 'btn-secondary' }} !px-3 !py-1.5 text-xs"
               @if($tab === $show) aria-current="page" @endif>
                {{ $tabLabels[$tab] }} <span class="ml-1 opacity-80">{{ $count }}</span>
            </a>
        @endforeach
    </nav>

    <x-ui.filter-bar method="GET" action="{{ route('admin.categories.index') }}" class="mt-3 !p-4">
        @if($show !== 'all')
            <input type="hidden" name="show" value="{{ $show }}">
        @endif
        <div class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-3">
            <div>
                <label class="form-label" for="categories-q">Buscar</label>
                <x-ui.input id="categories-q" name="q" :value="$q" maxlength="120" placeholder="Nombre o sinónimo" />
            </div>
            <x-ui.button type="submit" variant="primary" class="justify-center">Buscar</x-ui.button>
        </div>
    </x-ui.filter-bar>

    <p class="mt-4 text-sm text-slate-600">
        <strong class="text-slate-900">{{ $categories->count() === 1 ? '1 categoría' : $categories->count().' categorías' }}</strong>
        @unless($canMove)
            · <a href="{{ route('admin.categories.index') }}" class="focus-ring rounded font-medium text-brand-dark hover:underline">Quitar filtros</a>
        @endunless
        <span data-category-order-status role="status" class="ml-1"></span>
    </p>

    <section class="mt-3">
        @if($categories->isEmpty())
            <x-ui.empty-state title="No se encontraron categorías" description="{{ $canMove ? 'Crea la primera para organizar el catálogo.' : 'Prueba con otra búsqueda o quita los filtros.' }}">
                <x-slot name="action">
                    @if($canMove)
                        <a href="{{ route('admin.categories.create') }}" class="btn btn-primary">Nueva categoría</a>
                    @else
                        <a href="{{ route('admin.categories.index') }}" class="btn btn-primary">Ver todas las categorías</a>
                    @endif
                </x-slot>
            </x-ui.empty-state>
        @else
            <div class="table-wrap category-list" @if($canMove) data-category-list @endif>
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Categoría</th>
                            <th>Productos</th>
                            <th>Sinónimos</th>
                            <th>En la tienda</th>
                            @if($canMove)
                                <th>Orden</th>
                            @endif
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($categories as $category)
                            @php
                                $editUrl = route('admin.categories.edit', $category);
                                $depth = $canMove ? $category->depth : 0;
                                $synonymsCount = $category->synonyms->count();
                            @endphp
                            <tr data-category-row data-parent="{{ (int) $category->parent_id }}" data-depth="{{ $category->depth }}" @if($depth > 0) style="--category-depth: {{ $depth }}" @endif>
                                <td class="category-list__name">
                                    <a href="{{ $editUrl }}" class="category-list__link focus-ring rounded font-medium text-slate-900 hover:underline">{{ $category->name }}</a>
                                    @if(! $canMove && $category->parent_name)
                                        <p class="text-xs text-slate-500">En {{ $category->parent_name }}</p>
                                    @endif
                                </td>
                                <td class="category-list__products whitespace-nowrap text-sm">
                                    @if($category->products_count > 0)
                                        <a href="{{ route('admin.products.index', ['category_id' => $category->id]) }}" class="focus-ring rounded font-medium text-brand-dark hover:underline" aria-label="Ver los productos de {{ $category->name }}">{{ $category->products_count === 1 ? '1 producto' : $category->products_count.' productos' }}</a>
                                    @else
                                        <span class="text-slate-500">Sin productos</span>
                                    @endif
                                </td>
                                <td class="category-list__synonyms whitespace-nowrap text-sm {{ $synonymsCount > 0 ? 'text-slate-700' : 'text-slate-500' }}">{{ $synonymsCount > 0 ? $synonymsCount : 'Ninguno' }}</td>
                                <td class="category-list__state"><x-admin.categories.state :category="$category" /></td>
                                @if($canMove)
                                    <td class="category-list__order">
                                        <form action="{{ route('admin.categories.move', $category) }}" method="POST" class="flex" data-category-move>
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" name="direction" value="up" class="product-row-action-icon" aria-label="Subir {{ $category->name }}" @disabled($category->is_first)><x-ui.icon name="chevron-down" class="h-4 w-4 rotate-180" /></button>
                                            <button type="submit" name="direction" value="down" class="product-row-action-icon" aria-label="Bajar {{ $category->name }}" @disabled($category->is_last)><x-ui.icon name="chevron-down" class="h-4 w-4" /></button>
                                        </form>
                                    </td>
                                @endif
                                <td class="category-list__actions">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ $editUrl }}" class="category-list__open btn btn-secondary px-3 text-sm" aria-label="Abrir {{ $category->name }}">Abrir</a>
                                        <details data-action-menu class="relative inline-block text-left">
                                            <summary class="product-row-action-icon cursor-pointer" aria-label="Más acciones de {{ $category->name }}"><x-ui.icon name="more" class="h-5 w-5" /></summary>
                                            <div class="absolute right-0 z-30 mt-1 w-56 rounded-xl border border-slate-200 bg-white p-1 shadow-panel">
                                                <a href="{{ $editUrl }}" class="action-item md:hidden">Abrir</a>
                                                @if($category->products_count > 0)
                                                    <a href="{{ route('admin.products.index', ['category_id' => $category->id]) }}" class="action-item">Ver productos</a>
                                                @endif
                                                @if($category->in_menu)
                                                    <a href="{{ route('catalog.index', ['category_id' => $category->id]) }}" class="action-item">Ver en la tienda</a>
                                                @endif
                                                @if($canMove && ! ($category->is_first && $category->is_last))
                                                    <form action="{{ route('admin.categories.move', $category) }}" method="POST" data-category-move>
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" name="direction" value="first" class="action-item">Mover al principio</button>
                                                        <button type="submit" name="direction" value="last" class="action-item">Mover al final</button>
                                                    </form>
                                                @endif
                                                <x-admin.categories.visibility-form :category="$category" class="action-item" />
                                                @if($category->products_count === 0 && $category->children->isEmpty())
                                                    <x-admin.categories.delete-form :category="$category" class="action-item action-item--danger" />
                                                @endif
                                            </div>
                                        </details>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-app-layout>
