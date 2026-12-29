{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\ProductAdminController::index.
- Expects: $products paginator, $filters, $indexContextQuery, $tabs, option lists, $categories, $activeFiltersCount, ContaPyme sync status and availability.
- Owns: admin product listing. Prices and manual stock are edited right in the row (data-quick-edit, resources/js/admin/quick-edit.js).
- Styles: resources/css/admin/products.css turns each row into a short one on phones, where the row opens the editor.
- Notes: rows with options are edited in the product editor.
--}}
<x-app-layout>
    @php
        $tabLabels = [
            'all' => 'Todos',
            'price_review' => 'Precios por revisar',
            'active' => 'Activos',
            'inactive' => 'Inactivos',
            'no_stock' => 'Sin existencias',
            'without_photo' => 'Sin foto',
            'missing_contapyme' => 'No están en ContaPyme',
        ];
        $tabQuery = collect($indexContextQuery)->except(['page', 'status', 'media', 'stock', 'price'])->all();
        $formFiltersCount = collect([$filters['q'], $filters['category_id'], $filters['media'], $filters['stock'], $filters['status']])->filter(fn ($value) => filled($value))->count();
        $amount = static fn ($value): string => is_numeric($value)
            ? number_format((float) $value, fmod((float) $value, 1.0) === 0.0 ? 0 : 2, ',', '.')
            : '';
        $canSync = (bool) $contapymeSyncAvailability['can_run'];
        $syncNote = match ($contapymeSyncAvailability['reason']) {
            'running' => 'La sincronización está en curso.',
            'disabled' => 'La sincronización ContaPyme está deshabilitada en este entorno.',
            default => null,
        };
        $blockedIds = (array) session('productsInOrders', []);
        $blockedProducts = $blockedIds === [] ? collect() : \App\Modules\Catalog\Models\Product::query()->whereKey($blockedIds)->orderBy('name')->get(['id', 'name', 'sku', 'is_active']);
        $toDeactivate = $blockedProducts->where('is_active', true);
        $importErrors = (array) data_get(session('importReport'), 'errors', []);
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Productos">
            <x-slot name="actions">
                <div class="flex items-center gap-2">
                <a href="{{ route('admin.products.create') }}" class="btn btn-primary flex-1 justify-center">Nuevo producto</a>
                <x-ui.action-menu label="Más opciones">
                    <a href="{{ route('admin.products.import.create') }}" class="action-item">Importar desde Excel (CSV)</a>
                    <a href="{{ route('admin.products.inventory.pdf', $indexContextQuery) }}" class="action-item">Descargar existencias en PDF</a>
                    <form method="POST" action="{{ route('admin.contapyme.sync') }}" data-loading-form data-contapyme-sync-form data-contapyme-available-at="{{ $contapymeSyncAvailability['available_at'] }}">
                        @csrf
                        <button type="submit" class="action-item disabled:cursor-not-allowed disabled:opacity-60" data-contapyme-sync-button data-loading-label="Sincronizando…" @disabled(! $canSync)>
                            {{ $contapymeSyncAvailability['reason'] === 'running' ? 'Sincronización en curso' : 'Sincronizar stock ContaPyme' }}
                        </button>
                        @if($syncNote)
                            <p class="px-3 pb-2 text-xs text-slate-500" data-contapyme-sync-feedback aria-live="polite">{{ $syncNote }}</p>
                        @endif
                    </form>
                </x-ui.action-menu>
                </div>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <nav class="order-tabs" aria-label="Filtrar productos">
        @foreach($tabs as $key => $tab)
            @continue($tab['count'] === 0 && ! $tab['current'] && $key !== 'all')
            <a href="{{ route('admin.products.index', array_merge($tabQuery, $tab['filters'])) }}"
               class="btn {{ $tab['current'] ? 'btn-primary' : 'btn-secondary'.($key === 'price_review' ? ' !border-amber-300 !bg-amber-50' : '') }} !px-3 !py-1.5 text-xs"
               @if($tab['current']) aria-current="page" @endif>
                {{ $tabLabels[$key] }} <span class="ml-1 opacity-80">{{ number_format($tab['count'], 0, ',', '.') }}</span>
            </a>
        @endforeach
    </nav>

    {{-- A sync that never finished says nothing once it can run again. --}}
    @if(! $canSync || ! in_array($contapymeSyncStatus['state'] ?? null, ['queued', 'running'], true))
        @include('admin.products._contapyme-sync')
    @endif

    @if($blockedProducts->isNotEmpty())
        <x-ui.alert variant="warning" class="mt-3" :title="$blockedProducts->count() === 1 ? 'No se eliminó '.$blockedProducts->first()->name : 'No se eliminaron '.$blockedProducts->count().' productos'">
            <p>{{ $blockedProducts->count() === 1 ? 'Ya está en pedidos y su historial se perdería.' : 'Ya están en pedidos y su historial se perdería: '.$blockedProducts->pluck('sku')->implode(', ').'.' }}
                {{ $toDeactivate->isNotEmpty() ? 'Desactívalo para que los clientes no lo vean.' : 'Los clientes ya no lo ven porque está inactivo.' }}</p>
            @if($toDeactivate->isNotEmpty())
                <form action="{{ route('admin.products.bulk-action') }}" method="POST" class="mt-2" data-loading-form>
                    @csrf
                    <input type="hidden" name="action" value="deactivate">
                    @foreach($toDeactivate as $blocked)
                        <input type="hidden" name="product_ids[]" value="{{ $blocked->id }}">
                    @endforeach
                    @foreach($indexContextQuery as $key => $value)
                        <input type="hidden" name="index_context[{{ $key }}]" value="{{ $value }}">
                    @endforeach
                    <button type="submit" class="btn btn-secondary btn-sm" data-loading-label="Desactivando…">{{ $toDeactivate->count() === 1 ? 'Desactivar' : 'Desactivar los '.$toDeactivate->count() }}</button>
                </form>
            @endif
        </x-ui.alert>
    @endif

    @if($importErrors !== [])
        <x-ui.alert variant="warning" class="mt-3" :title="count($importErrors) === 1 ? 'Una fila no se importó' : count($importErrors).' filas no se importaron'">
            <ul class="mt-1 space-y-1 text-xs">
                @foreach(array_slice($importErrors, 0, 8) as $error)
                    <li>Fila {{ $error['row'] ?? '-' }}{{ filled($error['sku'] ?? null) ? ' ('.$error['sku'].')' : '' }}: {{ $error['message'] ?? 'Error de validación' }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    <div x-data="{ open: false }" class="mt-3">
        <button type="button" class="btn btn-secondary w-full justify-center xl:hidden" @click="open = ! open" :aria-expanded="open" aria-controls="products-filter-form">
            Buscar y filtrar{{ $formFiltersCount > 0 ? ' ('.$formFiltersCount.')' : '' }}
        </button>
        <x-ui.filter-bar id="products-filter-form" method="GET" action="{{ route('admin.products.index') }}" class="mt-3 hidden !p-4 xl:mt-0 xl:block" x-bind:class="{ '!block': open }">
            @if(filled($filters['price']))
                <input type="hidden" name="price" value="{{ $filters['price'] }}">
            @endif
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] xl:items-end">
                <div class="sm:col-span-2 xl:col-span-1">
                    <label class="form-label" for="products-q">Buscar</label>
                    <x-ui.input id="products-q" name="q" :value="$filters['q']" placeholder="Nombre, marca, SKU o descripción" />
                </div>
                <div>
                    <label class="form-label" for="products-category">Categoría</label>
                    <x-ui.select id="products-category" name="category_id">
                        <option value="">Todas</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) $filters['category_id'] === (string) $category->id)>{{ $category->name }}{{ $category->is_active ? '' : ' (oculta)' }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <div>
                    <label class="form-label" for="products-sort">Orden</label>
                    <x-ui.select id="products-sort" name="sort">
                        @foreach([
                            'newest' => 'Más recientes', 'oldest' => 'Más antiguos',
                            'name_asc' => 'Nombre A-Z', 'name_desc' => 'Nombre Z-A',
                            'price_desc' => 'Mayor precio', 'price_asc' => 'Menor precio',
                            'stock_desc' => 'Más existencias', 'stock_asc' => 'Menos existencias',
                            'most_awaited' => 'Más esperados por clientes',
                        ] as $value => $label)
                            <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <x-ui.button type="submit" variant="primary" class="w-full justify-center sm:col-span-2 xl:col-span-1 xl:w-auto">Buscar</x-ui.button>
            </div>

            <details class="mt-3" @if(filled($filters['media']) || filled($filters['stock']) || filled($filters['status'])) open @endif>
                <summary class="focus-ring cursor-pointer rounded text-sm font-medium text-slate-700">Más filtros</summary>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <label class="form-label" for="products-status">Estado</label>
                        <x-ui.select id="products-status" name="status">
                            <option value="">Todos</option>
                            @foreach($statusOptions as $status)
                                <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $status === 'active' ? 'Activos' : 'Inactivos' }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <div>
                        <label class="form-label" for="products-stock">Existencias</label>
                        <x-ui.select id="products-stock" name="stock">
                            <option value="">Todas</option>
                            @foreach($stockOptions as $stockOption)
                                <option value="{{ $stockOption }}" @selected($filters['stock'] === $stockOption)>{{ ['in_stock' => 'Con existencias', 'no_stock' => 'Sin existencias', 'missing_contapyme' => 'No están en ContaPyme'][$stockOption] ?? 'Sin definir' }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <div>
                        <label class="form-label" for="products-media">Fotos y archivos</label>
                        <x-ui.select id="products-media" name="media">
                            <option value="">Todos</option>
                            @foreach($mediaOptions as $mediaOption)
                                <option value="{{ $mediaOption }}" @selected($filters['media'] === $mediaOption)>{{ ['with_photo' => 'Con foto', 'without_photo' => 'Sin foto', 'with_sheet' => 'Con ficha técnica'][$mediaOption] ?? 'Con video' }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <div>
                        <label class="form-label" for="products-per-page">Por página</label>
                        <x-ui.select id="products-per-page" name="per_page">
                            @foreach($perPageOptions as $option)
                                <option value="{{ $option }}" @selected((int) $filters['per_page'] === $option)>{{ $option }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                </div>
            </details>
        </x-ui.filter-bar>
    </div>

    <p class="mt-4 text-sm text-slate-600">
        <strong class="text-slate-900">{{ $products->total() === 1 ? '1 producto' : number_format($products->total(), 0, ',', '.').' productos' }}</strong>
        @if($activeFiltersCount > 0)
            · <a href="{{ route('admin.products.index') }}" class="focus-ring rounded font-medium text-brand-dark hover:underline">Quitar filtros</a>
        @endif
    </p>

    <section class="mt-3">
        @if($products->isEmpty())
            <x-ui.empty-state
                :title="$filters['price'] === 'review' ? 'No hay precios por revisar' : 'No se encontraron productos'"
                :description="$filters['price'] === 'review' ? 'Todos los productos activos tienen precio Oro y Plata.' : 'Prueba con otra búsqueda o quita los filtros.'"
            >
                <x-slot name="action">
                    <a href="{{ route('admin.products.index') }}" class="btn btn-primary">Ver todos los productos</a>
                </x-slot>
            </x-ui.empty-state>
        @else
            <div class="table-wrap product-list" data-bulk-table>
                <table class="table-base">
                    <thead>
                        <tr>
                            <th class="w-10"><input type="checkbox" class="form-checkbox" data-bulk-master aria-label="Seleccionar todos"></th>
                            <th>Producto</th>
                            <th><span class="product-prices__head"><span>Precio Oro</span><span>Precio Plata</span></span></th>
                            <th>Existencias</th>
                            <th>Activo</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($products as $product)
                            @php
                                $options = $product->activeVariantsCollection();
                                $hasOptions = $options->isNotEmpty();
                                $editUrl = route('admin.products.edit', array_merge(['product' => $product], $indexContextQuery));
                                $priceIssue = ! $product->is_active
                                    ? null
                                    : ($hasOptions
                                        ? $options->map(fn ($option) => \App\Modules\Catalog\Support\PriceReview::issue($option))->filter()->first()
                                        : \App\Modules\Catalog\Support\PriceReview::issue($product));
                                $range = static function (string $field) use ($options, $product, $hasOptions, $amount): string {
                                    $values = $hasOptions ? $options->pluck($field)->map(fn ($value) => (float) $value) : collect([(float) $product->{$field}]);

                                    return '$'.$amount($values->min()).($values->min() === $values->max() ? '' : ' a $'.$amount($values->max()));
                                };
                                $available = $product->available_stock;
                                $reserved = (float) $product->reserved_stock;
                            @endphp
                            <tr @class(['is-inactive' => ! $product->is_active])>
                                <td class="product-list__select"><input type="checkbox" class="form-checkbox" data-bulk-row value="{{ $product->id }}" aria-label="Seleccionar {{ $product->name }}"></td>
                                <td class="product-list__product">
                                    <x-ui.product-thumb :product="$product" size="sm" />
                                    <div class="min-w-0">
                                        <a href="{{ $editUrl }}" class="product-list__link focus-ring rounded font-medium text-slate-900 hover:underline">{{ $product->name }}</a>
                                        <p class="text-xs text-slate-500"><span class="font-medium text-slate-700">{{ $product->sku }}</span>@if($product->category)<span class="product-list__category"> · {{ $product->category->name }}</span>@endif @if($product->is_vat_excluded)<span class="whitespace-nowrap">· Excluido de IVA</span>@endif</p>
                                    </div>
                                </td>
                                <td class="product-list__prices">
                                    @if($hasOptions)
                                        <div class="product-prices tabular-nums text-slate-900"><span>{{ $range('price') }}</span><span>{{ $range('silver_price') }}</span></div>
                                        <a href="{{ $editUrl }}#variantes-producto" class="product-list__desktop text-xs font-medium text-brand-dark hover:underline">{{ $options->count() === 1 ? '1 variante' : $options->count().' variantes' }}: cambiar precios</a>
                                    @else
                                        <form action="{{ route('admin.products.prices', $product) }}" method="POST" class="product-list__desktop" data-quick-edit>
                                            @csrf
                                            @method('PATCH')
                                            <div class="product-prices">
                                                <input type="text" inputmode="decimal" name="price" value="{{ $amount($product->price ?? 0) }}" class="quick-input" aria-label="Precio Oro de {{ $product->name }}" autocomplete="off" required>
                                                <input type="text" inputmode="decimal" name="silver_price" value="{{ $amount($product->silver_price ?? 0) }}" class="quick-input" aria-label="Precio Plata de {{ $product->name }}" autocomplete="off" required>
                                            </div>
                                            <div class="quick-actions"><button type="submit" class="btn btn-primary quick-save" data-quick-save hidden>Guardar</button><p class="text-xs" data-quick-message aria-live="polite"></p></div>
                                        </form>
                                        <p class="product-list__phone">Oro {{ $range('price') }} · Plata {{ $range('silver_price') }}</p>
                                    @endif
                                    <p class="text-xs font-medium text-amber-800" data-price-issue @if(! $priceIssue) hidden @endif>{{ $priceIssue }}</p>
                                </td>
                                <td class="product-list__stock">
                                    @if($hasOptions || $product->isStockManagedByContaPyme())
                                        <span class="font-medium tabular-nums {{ $available !== null && $available <= 0 ? 'text-red-700' : 'text-slate-900' }}" @if(! $hasOptions) title="Gestionado por ContaPyme" @endif>{{ $available === null ? 'Sin definir' : ($available <= 0 ? 'Agotado' : $amount($available)) }}@if($available > 0)<span class="product-list__phone"> und.</span>@endif</span>
                                    @else
                                        <form action="{{ route('admin.products.stock', $product) }}" method="POST" class="product-list__desktop" data-quick-edit>
                                            @csrf
                                            @method('PATCH')
                                            <input id="stock-product-{{ $product->id }}" type="text" inputmode="decimal" name="stock" value="{{ $amount($product->stock) }}" placeholder="Sin definir" class="quick-input" aria-label="Existencias de {{ $product->name }}" autocomplete="off">
                                            <div class="quick-actions"><button type="submit" class="btn btn-primary quick-save" data-quick-save hidden>Guardar</button><p class="text-xs" data-quick-message aria-live="polite"></p></div>
                                        </form>
                                        <span class="product-list__phone tabular-nums {{ $available !== null && $available <= 0 ? 'text-red-700' : '' }}">{{ $available === null ? 'Sin definir' : ($available <= 0 ? 'Agotado' : $amount($available)) }}@if($available > 0)<span class="product-list__phone"> und.</span>@endif</span>
                                    @endif
                                    @if($reserved > 0)
                                        <p class="product-list__desktop text-xs text-slate-500">{{ $amount($reserved) }} {{ $reserved === 1.0 ? 'apartada en pedidos' : 'apartadas en pedidos' }}</p>
                                    @endif
                                    @if($product->pending_stock_alerts_count > 0)
                                        <p class="product-list__desktop text-xs font-semibold text-brand-dark">{{ $product->pending_stock_alerts_count === 1 ? '1 cliente lo espera' : $product->pending_stock_alerts_count.' clientes lo esperan' }}</p>
                                    @endif
                                </td>
                                <td class="product-list__active">
                                    <form action="{{ route('admin.products.status', $product) }}" method="POST" class="product-list__desktop">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_active" value="{{ $product->is_active ? 0 : 1 }}">
                                        <button type="submit" class="product-status-switch {{ $product->is_active ? 'is-on' : 'is-off' }}" title="{{ $product->is_active ? 'Los clientes lo ven. Clic para desactivarlo.' : 'Los clientes no lo ven. Clic para activarlo.' }}" aria-label="{{ $product->is_active ? 'Desactivar '.$product->name : 'Activar '.$product->name }}">
                                            <span class="product-status-switch-thumb"></span>
                                        </button>
                                    </form>
                                    @if(! $product->is_active)
                                        <span class="product-list__phone badge badge-neutral">Inactivo</span>
                                    @endif
                                </td>
                                <td class="product-list__actions">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ $editUrl }}" class="product-list__desktop product-list__edit btn btn-secondary px-3 text-sm" aria-label="Editar {{ $product->name }}">Editar</a>
                                        <details data-action-menu class="relative inline-block text-left">
                                            <summary class="product-row-action-icon cursor-pointer" aria-label="Más acciones de {{ $product->name }}"><x-ui.icon name="more" class="h-5 w-5" /></summary>
                                            <div class="absolute right-0 z-30 mt-1 w-48 rounded-xl border border-slate-200 bg-white p-1 shadow-panel">
                                                <a href="{{ $editUrl }}" class="action-item xl:hidden">Editar</a>
                                                @if($product->is_active)
                                                    <a href="{{ route('products.show', $product) }}" target="_blank" rel="noopener" class="action-item">Ver como cliente</a>
                                                @endif
                                                <form action="{{ route('admin.products.duplicate', $product) }}" method="POST" data-confirm="¿Duplicar {{ $product->name }}? La copia queda inactiva hasta que la actives.">
                                                    @csrf
                                                    @foreach($indexContextQuery as $key => $value)
                                                        <input type="hidden" name="index_context[{{ $key }}]" value="{{ $value }}">
                                                    @endforeach
                                                    <button type="submit" class="action-item" aria-label="Duplicar {{ $product->name }}">Duplicar</button>
                                                </form>
                                                <form action="{{ route('admin.products.status', $product) }}" method="POST" class="md:hidden">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="is_active" value="{{ $product->is_active ? 0 : 1 }}">
                                                    <button type="submit" class="action-item">{{ $product->is_active ? 'Desactivar' : 'Activar' }}</button>
                                                </form>
                                                <form action="{{ route('admin.products.destroy', $product) }}" method="POST" data-confirm-danger data-confirm="¿Eliminar {{ $product->name }}? No se puede deshacer. Si ya está en pedidos, no se elimina.">
                                                    @csrf
                                                    @method('DELETE')
                                                    @foreach($indexContextQuery as $key => $value)
                                                        <input type="hidden" name="index_context[{{ $key }}]" value="{{ $value }}">
                                                    @endforeach
                                                    <button type="submit" class="action-item action-item--danger" aria-label="Eliminar {{ $product->name }}">Eliminar</button>
                                                </form>
                                            </div>
                                        </details>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <form action="{{ route('admin.products.bulk-action') }}" method="POST" class="product-bulk" data-bulk-form data-confirm="¿Aplicar a los productos seleccionados?" hidden>
                @csrf
                <input type="hidden" name="action" value="" data-bulk-action-input>
                <div class="hidden" data-bulk-selected-inputs></div>
                @foreach($indexContextQuery as $key => $value)
                    <input type="hidden" name="index_context[{{ $key }}]" value="{{ $value }}">
                @endforeach
                <p class="text-sm text-slate-700">Seleccionados: <strong data-bulk-count>0</strong></p>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-secondary" data-bulk-action-trigger data-bulk-action-value="activate" data-bulk-confirm="¿Activar los productos seleccionados?" data-bulk-submit disabled>Activar</button>
                    <button type="submit" class="btn btn-secondary" data-bulk-action-trigger data-bulk-action-value="deactivate" data-confirm-danger data-bulk-confirm="¿Desactivar los productos seleccionados? Los clientes dejarán de verlos." data-bulk-submit disabled>Desactivar</button>
                    <button type="submit" class="btn btn-danger" data-bulk-action-trigger data-bulk-action-value="delete" data-confirm-danger data-bulk-confirm="¿Eliminar los productos seleccionados? No se puede deshacer. Los que ya están en pedidos no se eliminan." data-bulk-submit disabled>Eliminar</button>
                </div>
            </form>

            <div class="mt-4">
                <x-ui.pagination :paginator="$products" />
            </div>
        @endif
    </section>
</x-app-layout>
