@push('head')
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta name="robots" content="{{ $robotsContent }}">
@endpush

{{--
View contract:
- Source: App\Modules\Catalog\Http\Controllers\CatalogController::__invoke.
- Expects: $products paginator, $categories tree, $search ProductSearchQuery, $canonicalUrl, $robotsContent,
  optional $distributorTier, $showTierExperience, $tierMetrics for authenticated distributors.
- Owns: filter chips, category links, sort controls, and catalog layout.
- Notes: search, ranking, validation, and AJAX payloads stay in CatalogController/SearchEngineInterface.
--}}
@php
    $showTierExperience = (bool) ($showTierExperience ?? false);
    $distributorTier = $distributorTier ?? null;
    $tierMetrics = $tierMetrics ?? null;
    $tierPricingMode = $showTierExperience && $distributorTier
        ? $distributorTier->pricingMode()
        : 'single';
@endphp
<x-app-layout>
    {{-- Presentation state derived from the search query and category tree; no catalog query logic belongs here. --}}
    @php
        $resultsTotal = method_exists($products, 'total') ? $products->total() : $products->count();
        $sortOptions = [
            \App\Modules\Shared\ValueObjects\ProductSearchQuery::SORT_RELEVANCE => 'Relevancia',
            \App\Modules\Shared\ValueObjects\ProductSearchQuery::SORT_NAME_ASC => 'Nombre (A-Z)',
            \App\Modules\Shared\ValueObjects\ProductSearchQuery::SORT_NAME_DESC => 'Nombre (Z-A)',
            \App\Modules\Shared\ValueObjects\ProductSearchQuery::SORT_STOCK_DESC => 'Mayor stock',
        ];
        $selectedSort = $search->sort ?? \App\Modules\Shared\ValueObjects\ProductSearchQuery::SORT_RELEVANCE;

        $flattenCategories = static function ($nodes) use (&$flattenCategories) {
            return collect($nodes)->flatMap(function ($category) use (&$flattenCategories) {
                $children = $category->children ?? collect();

                return collect([$category])->concat($flattenCategories($children));
            });
        };

        $flatCategories = $flattenCategories(collect($categories));
        $quickCategories = collect($categories)->take(8)->values();
        $selectedCategory = $search->categoryId !== null
            ? $flatCategories->firstWhere('id', $search->categoryId)
            : null;
        $categoryBaseQuery = request()->except(['category_id', 'page']);
        $allCategoriesUrl = route(
            'catalog.index',
            array_filter(
                $categoryBaseQuery,
                static fn ($value) => ! is_null($value) && $value !== ''
            )
        );
        $categoryUrlFor = static function (int $categoryId) use ($categoryBaseQuery): string {
            $query = array_merge($categoryBaseQuery, ['category_id' => $categoryId]);

            return route(
                'catalog.index',
                array_filter(
                    $query,
                    static fn ($value) => ! is_null($value) && $value !== ''
                )
            );
        };

        $activeFiltersCount = collect([
            filled($search->term),
            $selectedCategory !== null,
            ! $search->includeChildren,
            $selectedSort !== \App\Modules\Shared\ValueObjects\ProductSearchQuery::SORT_RELEVANCE,
            $search->perPage !== 20,
        ])->filter()->count();
    @endphp

    <x-slot name="catalogToolbar">
        <form
            method="GET"
            action="{{ route('catalog.index') }}"
            class="catalog-toolbar catalog-toolbar--search-only"
        >
            {{-- Searching keeps the filters chosen in the catalog bar. --}}
            @if($search->categoryId !== null)<input type="hidden" name="category_id" value="{{ $search->categoryId }}">@endif
            @if(! $search->includeChildren)<input type="hidden" name="include_children" value="0">@endif
            <input type="hidden" name="sort" value="{{ $selectedSort }}">
            @if($search->perPage !== 20)<input type="hidden" name="per_page" value="{{ $search->perPage }}">@endif

            <div class="catalog-toolbar-controls">
                <div class="catalog-search-field">
                    <label class="sr-only" for="catalog-top-search">Buscar productos</label>
                    <svg xmlns="http://www.w3.org/2000/svg" class="catalog-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8" />
                        <path d="m21 21-4.35-4.35" />
                    </svg>
                    <input
                        id="catalog-top-search"
                        type="text"
                        name="term"
                        value="{{ $search->term }}"
                        placeholder="Buscar producto, SKU, marca o categoría"
                        class="catalog-search-input"
                    >
                </div>

            </div>
        </form>
    </x-slot>

    <section
        class="catalog-page"
        x-data="{
            filtersOpen: false
        }"
        @catalog-filters.window="filtersOpen = true"
    >
        @if($showTierExperience && $tierMetrics && $distributorTier === \App\Modules\Shared\Enums\DistributorTier::Gold)
            <div class="catalog-tier-stack">
                <x-tier.metrics-grid :tier="$distributorTier" :metrics="$tierMetrics" />
            </div>
        @endif

        @guest
        <div class="catalog-trust-strip" aria-label="Beneficios del portal">
            <div><span class="catalog-trust-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 6h12v11H3z"/><path d="M15 10h3l3 3v4h-6z"/><circle cx="7" cy="19" r="1.6"/><circle cx="18" cy="19" r="1.6"/><path d="M3 10h12"/></svg></span><span><strong>Compra mayorista</strong><small>Precios para distribuidores</small></span></div>
            <div><span class="catalog-trust-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16v16H4z"/><path d="M8 12h8M12 8l4 4-4 4"/></svg></span><span><strong>Envíos nacionales</strong><small>Entrega a todo el país</small></span></div>
            <div><span class="catalog-trust-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 15a4 4 0 0 1-4 4h-1l-3 2v-2h-2a4 4 0 0 1-4-4V9a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4z"/><path d="M10 11h.01M15 11h.01"/></svg></span><span><strong>Asesoría especializada</strong><small>Te ayudamos a elegir</small></span></div>
            <div><span class="catalog-trust-icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 3h8l4 4v14H6z"/><path d="M14 3v5h5M9 15h6M9 18h4M9 12h3"/></svg></span><span><strong>Soporte técnico</strong><small>Documentos por producto</small></span></div>
        </div>
        @endguest

        <div class="catalog-mobile-categories">
            <a
                href="{{ $allCategoriesUrl }}"
                class="catalog-category-chip {{ $search->categoryId === null ? 'is-active' : '' }}"
            >
                Todas
            </a>

            @foreach($quickCategories as $category)
                @php
                    $categoryUrl = $categoryUrlFor($category->id);
                    $isActiveCategory = $search->categoryId === $category->id;
                @endphp

                <a
                    href="{{ $categoryUrl }}"
                    class="catalog-category-chip {{ $isActiveCategory ? 'is-active' : '' }}"
                >
                    {{ $category->name }}
                </a>
            @endforeach
        </div>

        <div class="catalog-head">
            <header class="catalog-results-heading">
                <h2>{{ filled($search->term) ? 'Resultados para “'.$search->term.'”' : ($selectedCategory?->name ?? 'Productos para tu operación') }}</h2>
                <p>{{ number_format($resultsTotal, 0, ',', '.') }} {{ $resultsTotal === 1 ? 'producto disponible' : 'productos disponibles' }}</p>
            </header>

        {{-- Desktop filters. Below lg the same options live in the filter sheet at the end of this view. --}}
        <form method="GET" action="{{ route('catalog.index') }}" class="catalog-bar" aria-label="Filtros del catálogo" data-portal-tour-target="filters-desktop">
            @if(filled($search->term))<input type="hidden" name="term" value="{{ $search->term }}">@endif

            @if($search->categoryId !== null)<input type="hidden" name="category_id" value="{{ $search->categoryId }}">@endif

            @if($activeFiltersCount > 0)
                <a href="{{ route('catalog.index') }}" class="catalog-bar-clear">Limpiar filtros</a>
            @endif

            {{-- A native select cannot limit its height, so this is a menu of links: six visible, the rest by scrolling. --}}
            <div
                class="catalog-bar-field catalog-bar-field--category"
                x-data="{
                    open: false,
                    links() { return [...this.$refs.list.querySelectorAll('a')] },
                    show() {
                        this.open = true;
                        this.$nextTick(() => (this.$refs.list.querySelector('[aria-current]') ?? this.links()[0]).focus());
                    },
                    close() { this.open = false; this.$refs.trigger.focus() },
                    move(step) {
                        const links = this.links();
                        const next = links.indexOf(document.activeElement) + step;
                        links[Math.max(0, Math.min(links.length - 1, next))].focus();
                    },
                }"
                @click.outside="open = false"
                @focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) open = false"
                @keydown.escape="if (open) close()"
            >
                <span id="catalog-bar-category-label" class="catalog-bar-label">Categoría</span>
                <div class="min-w-0">
                    <button
                        type="button"
                        id="catalog-bar-category"
                        class="catalog-category-trigger"
                        x-ref="trigger"
                        @click="open ? close() : show()"
                        @keydown.arrow-down.prevent="show()"
                        x-bind:aria-expanded="open.toString()"
                        aria-expanded="false"
                        aria-controls="catalog-bar-category-menu"
                        aria-labelledby="catalog-bar-category-label catalog-bar-category-value"
                    >
                        <span id="catalog-bar-category-value" class="truncate">{{ $selectedCategory?->name ?? 'Todas' }}</span>
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </button>

                    <nav
                        id="catalog-bar-category-menu"
                        class="catalog-category-menu"
                        aria-label="Categorías del catálogo"
                        x-cloak
                        x-show="open"
                        x-ref="list"
                        @keydown.arrow-down.prevent="move(1)"
                        @keydown.arrow-up.prevent="move(-1)"
                        @keydown.home.prevent="links()[0].focus()"
                        @keydown.end.prevent="links().at(-1).focus()"
                    >
                        <a href="{{ $allCategoriesUrl }}" @if($search->categoryId === null) aria-current="true" @endif>Todas las categorías</a>
                        @foreach($categories as $category)
                            @include('catalog._category-menu-link', ['category' => $category, 'depth' => 0])
                        @endforeach
                    </nav>
                </div>
            </div>

            @if($selectedCategory)
                <div class="catalog-bar-field">
                    <label class="sr-only" for="catalog-bar-scope">Alcance</label>
                    <x-ui.select id="catalog-bar-scope" name="include_children" onchange="this.form.submit()">
                        <option value="1" @selected($search->includeChildren)>Incluir subcategorías</option>
                        <option value="0" @selected(! $search->includeChildren)>Solo esta categoría</option>
                    </x-ui.select>
                </div>
            @endif

            <div class="catalog-bar-field">
                <label for="catalog-bar-sort">Ordenar</label>
                <x-ui.select id="catalog-bar-sort" name="sort" onchange="this.form.submit()">
                    @foreach($sortOptions as $sortKey => $sortLabel)
                        <option value="{{ $sortKey }}" @selected($selectedSort === $sortKey)>{{ $sortLabel }}</option>
                    @endforeach
                </x-ui.select>
            </div>

            <div class="catalog-bar-field">
                <label for="catalog-bar-per-page">Mostrar<span class="sr-only"> productos por página</span></label>
                <x-ui.select id="catalog-bar-per-page" name="per_page" onchange="this.form.submit()">
                    @foreach([20, 30, 40, 50] as $perPageOption)
                        <option value="{{ $perPageOption }}" @selected($search->perPage === $perPageOption)>{{ $perPageOption }}</option>
                    @endforeach
                </x-ui.select>
            </div>

            <noscript><button type="submit" class="btn btn-primary">Aplicar</button></noscript>
        </form>
        </div>

        <div class="min-w-0">
            @if($products->isEmpty())
                <x-ui.empty-state-panel
                    eyebrow="Búsqueda sin coincidencias"
                    title="No encontramos productos para esta búsqueda"
                    description="Prueba con otro término, cambia la categoría o ajusta los filtros para ampliar los resultados del catálogo."
                >
                    <x-slot name="icon">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-9 w-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                            <circle cx="11" cy="11" r="6.5" />
                            <path d="m20 20-3.5-3.5" />
                            <path d="M9 11h4" />
                        </svg>
                    </x-slot>
                    <x-slot name="action">
                        <a href="{{ route('catalog.index') }}" class="btn btn-primary">Ver todo el catálogo</a>
                        @if($activeFiltersCount > 0 || filled($search->term))
                            <a href="{{ route('catalog.index') }}" class="btn btn-secondary">Quitar filtros</a>
                        @endif
                    </x-slot>
                </x-ui.empty-state-panel>
            @else
                <x-catalog.product-grid-section
                    id="catalog-results"
                    :products="$products"
                    list-key="catalog"
                    :pricing-mode="$tierPricingMode"
                    :tier="$distributorTier"
                    :show-load-more="false"
                />
            @endif

        </div>

        @include('catalog._floating-support-cards')

        <div x-cloak x-show="filtersOpen" x-transition class="fixed inset-0 z-[70] lg:hidden" aria-label="Filtros del catálogo">
            <div class="absolute inset-0 bg-slate-950/45" @click="filtersOpen = false"></div>
            <form method="GET" action="{{ route('catalog.index') }}" class="absolute inset-x-3 bottom-3 max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-panel" @click.stop>
                @if(filled($search->term))<input type="hidden" name="term" value="{{ $search->term }}">@endif
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div><p class="text-base font-bold text-slate-900">Filtros</p><p class="mt-0.5 text-xs text-slate-500">Ajusta los resultados del catálogo.</p></div>
                    <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 text-slate-500 focus-ring" @click="filtersOpen = false" aria-label="Cerrar filtros">×</button>
                </div>
                <label class="form-label" for="catalog-mobile-filter-category">Categoría</label>
                <x-ui.select id="catalog-mobile-filter-category" name="category_id">
                    <option value="">Todas las categorías</option>
                    @foreach($categories as $category)
                        @include('catalog._category-option', ['category' => $category, 'depth' => 0, 'selected' => $search->categoryId])
                    @endforeach
                </x-ui.select>
                <label class="form-label mt-4" for="catalog-mobile-filter-scope">Alcance</label>
                <x-ui.select id="catalog-mobile-filter-scope" name="include_children">
                    <option value="1" @selected($search->includeChildren)>Incluir subcategorías</option>
                    <option value="0" @selected(! $search->includeChildren)>Solo categoría seleccionada</option>
                </x-ui.select>
                <label class="form-label mt-4" for="catalog-mobile-filter-sort">Ordenar por</label>
                <x-ui.select id="catalog-mobile-filter-sort" name="sort">
                    @foreach($sortOptions as $sortKey => $sortLabel)
                        <option value="{{ $sortKey }}" @selected($selectedSort === $sortKey)>{{ $sortLabel }}</option>
                    @endforeach
                </x-ui.select>
                <label class="form-label mt-4" for="catalog-mobile-filter-per-page">Productos por página</label>
                <x-ui.select id="catalog-mobile-filter-per-page" name="per_page">
                    <option value="20" @selected($search->perPage === 20)>20 productos</option>
                    <option value="30" @selected($search->perPage === 30)>30 productos</option>
                    <option value="40" @selected($search->perPage === 40)>40 productos</option>
                    <option value="50" @selected($search->perPage === 50)>50 productos</option>
                </x-ui.select>
                <div class="mt-5 grid grid-cols-2 gap-3">
                    <a href="{{ route('catalog.index') }}" class="btn btn-secondary justify-center">Limpiar</a>
                    <x-ui.button type="submit" variant="primary" class="justify-center">Aplicar</x-ui.button>
                </div>
            </form>
        </div>
    </section>
    <x-catalog.stock-alert-modal />
</x-app-layout>
