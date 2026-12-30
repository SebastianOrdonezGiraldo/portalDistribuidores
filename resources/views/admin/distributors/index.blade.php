{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\DistributorAdminController::index.
- Expects: $distributors paginator, $filters, $tabs, option lists, $advisors, $identityRequests, $activeFiltersCount.
- Owns: company listing. The advisor is assigned right in the row (data-quick-select) or to several at once.
- Styles: resources/css/admin/distributors.css turns each row into a short one on phones, where the row opens the company.
--}}
<x-app-layout>
    @php
        $tabLabels = [
            'all' => 'Todas',
            'pending' => 'Por aprobar',
            'without_advisor' => 'Sin asesor',
            'active' => 'Activas',
            'suspended' => 'Suspendidas',
            'gold' => 'ICM Oro',
        ];
        $searchQuery = array_filter(\Illuminate\Support\Arr::only($filters, ['q', 'sort', 'per_page']));
        $formFiltersCount = collect([$filters['q'], $filters['status'], $filters['tier'], $filters['advisor'], $filters['relation']])->filter(fn ($value) => filled($value))->count();
        $activeAdvisors = $advisors->where('is_active', true);
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Empresas distribuidoras">
            <x-slot name="actions">
                <a href="{{ route('admin.distributors.create') }}" class="btn btn-primary justify-center">Nueva empresa distribuidora</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <nav class="order-tabs" aria-label="Filtrar empresas">
        @foreach($tabs as $key => $tab)
            @continue($tab['count'] === 0 && ! $tab['current'] && $key !== 'all')
            <a href="{{ route('admin.distributors.index', array_merge($searchQuery, $tab['filters'])) }}"
               class="btn {{ $tab['current'] ? 'btn-primary' : 'btn-secondary'.(in_array($key, ['pending', 'without_advisor'], true) ? ' !border-amber-300 !bg-amber-50' : '') }} !px-3 !py-1.5 text-xs"
               @if($tab['current']) aria-current="page" @endif>
                {{ $tabLabels[$key] }} <span class="ml-1 opacity-80">{{ number_format($tab['count'], 0, ',', '.') }}</span>
            </a>
        @endforeach
    </nav>

    @if($identityRequests->isNotEmpty())
        <section id="cambios-de-identidad" class="mt-3 scroll-mt-24 rounded-xl border border-amber-300 bg-amber-50 p-4">
            <h2 class="font-semibold text-slate-900">Piden cambiar su Razón Social o NIT</h2>
            <ul class="mt-2 space-y-2 text-sm">
                @foreach($identityRequests as $identityRequest)
                    <li class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-slate-700">{{ $identityRequest->previous_name }} · {{ $identityRequest->created_at->diffForHumans() }}</span>
                        <a href="{{ route('admin.distributors.edit', $identityRequest->distributor_id) }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">Revisar</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div x-data="{ open: false }" class="mt-3">
        <button type="button" class="btn btn-secondary w-full justify-center xl:hidden" @click="open = ! open" :aria-expanded="open" aria-controls="distributors-filter-form">
            Buscar y filtrar{{ $formFiltersCount > 0 ? ' ('.$formFiltersCount.')' : '' }}
        </button>
        <x-ui.filter-bar id="distributors-filter-form" method="GET" action="{{ route('admin.distributors.index') }}" class="mt-3 hidden !p-4 xl:mt-0 xl:block" x-bind:class="{ '!block': open }">
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] xl:items-end">
                <div class="sm:col-span-2 xl:col-span-1">
                    <label class="form-label" for="distributors-q">Buscar</label>
                    <x-ui.input id="distributors-q" name="q" :value="$filters['q']" placeholder="Empresa, NIT, contacto, correo, teléfono o ciudad" />
                </div>
                <div>
                    <label class="form-label" for="distributors-advisor">Asesor</label>
                    <x-ui.select id="distributors-advisor" name="advisor">
                        <option value="">Todos</option>
                        <option value="none" @selected($filters['advisor'] === 'none')>Sin asesor</option>
                        @foreach($advisors as $advisor)
                            <option value="{{ $advisor->id }}" @selected($filters['advisor'] === (string) $advisor->id)>{{ $advisor->name }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <div>
                    <label class="form-label" for="distributors-sort">Orden</label>
                    <x-ui.select id="distributors-sort" name="sort">
                        @foreach(['newest' => 'Más recientes', 'oldest' => 'Más antiguas', 'name_asc' => 'Nombre A-Z', 'name_desc' => 'Nombre Z-A', 'orders_desc' => 'Más pedidos'] as $value => $label)
                            <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
                <x-ui.button type="submit" variant="primary" class="w-full justify-center sm:col-span-2 xl:col-span-1 xl:w-auto">Buscar</x-ui.button>
            </div>

            <details class="mt-3" @if(filled($filters['status']) || filled($filters['tier']) || filled($filters['relation'])) open @endif>
                <summary class="focus-ring cursor-pointer rounded text-sm font-medium text-slate-700">Más filtros</summary>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <label class="form-label" for="distributors-status">Estado</label>
                        <x-ui.select id="distributors-status" name="status">
                            <option value="">Todos</option>
                            @foreach($statusOptions as $statusKey => $statusLabel)
                                <option value="{{ $statusKey }}" @selected($filters['status'] === $statusKey)>{{ $statusLabel }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <div>
                        <label class="form-label" for="distributors-tier">Nivel</label>
                        <x-ui.select id="distributors-tier" name="tier">
                            <option value="">Todos</option>
                            @foreach($tierOptions as $tierKey => $tierLabel)
                                <option value="{{ $tierKey }}" @selected($filters['tier'] === $tierKey)>{{ $tierLabel }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <div>
                        <label class="form-label" for="distributors-relation">Cuenta y pedidos</label>
                        <x-ui.select id="distributors-relation" name="relation">
                            <option value="">Todas</option>
                            @foreach($relationOptions as $relation)
                                <option value="{{ $relation }}" @selected($filters['relation'] === $relation)>{{ ['with_users' => 'Con cuenta de acceso', 'without_users' => 'Sin cuenta de acceso', 'with_orders' => 'Con pedidos'][$relation] ?? 'Sin pedidos' }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <div>
                        <label class="form-label" for="distributors-per-page">Por página</label>
                        <x-ui.select id="distributors-per-page" name="per_page">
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
        <strong class="text-slate-900">{{ $distributors->total() === 1 ? '1 empresa' : number_format($distributors->total(), 0, ',', '.').' empresas' }}</strong>
        @if($activeFiltersCount > 0)
            · <a href="{{ route('admin.distributors.index') }}" class="focus-ring rounded font-medium text-brand-dark hover:underline">Quitar filtros</a>
        @endif
    </p>
    <x-input-error :messages="array_merge($errors->get('distributor_ids'), $errors->get('assign_advisor_id'))" class="mt-2" />

    <section class="mt-3">
        @if($distributors->isEmpty())
            <x-ui.empty-state title="No se encontraron empresas" description="Prueba con otra búsqueda o quita los filtros.">
                <x-slot name="action">
                    <a href="{{ route('admin.distributors.index') }}" class="btn btn-primary">Ver todas las empresas</a>
                </x-slot>
            </x-ui.empty-state>
        @else
            <div class="table-wrap company-list" data-bulk-table>
                <table class="table-base">
                    <thead>
                        <tr>
                            <th class="w-10"><input type="checkbox" class="form-checkbox" data-bulk-master aria-label="Seleccionar todas"></th>
                            <th>Empresa</th>
                            <th>Contacto</th>
                            <th>Asesor</th>
                            <th>Nivel</th>
                            <th>Pedidos</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($distributors as $distributor)
                            @php
                                $editUrl = route('admin.distributors.edit', $distributor);
                                $isPending = $distributor->status === \App\Modules\Shared\Enums\DistributorStatus::PendingReview;
                                $account = $distributor->user;
                                $whatsappUrl = $distributor->whatsappUrl();
                                $ordersCount = (int) $distributor->orders_count;
                                $latestOrderAt = $distributor->latest_order_at ? \Illuminate\Support\Carbon::parse($distributor->latest_order_at) : null;
                            @endphp
                            <tr>
                                <td class="company-list__select"><input type="checkbox" class="form-checkbox" name="distributor_ids[]" value="{{ $distributor->id }}" form="assign-advisor-form" data-bulk-row aria-label="Seleccionar {{ $distributor->name }}"></td>
                                <td class="company-list__company">
                                    <a href="{{ $editUrl }}" class="company-list__link focus-ring rounded font-medium text-slate-900 hover:underline">{{ $distributor->name }}</a>
                                    <p class="text-xs text-slate-500">{{ $distributor->nit ? 'NIT '.$distributor->nit : 'Sin NIT' }}{{ $distributor->city ? ' · '.$distributor->city : '' }}</p>
                                    @unless($distributor->isActive())
                                        <x-ui.status-badge :status="$distributor->status" class="mt-1" />
                                    @endunless
                                </td>
                                <td class="company-list__contact">
                                    <p class="text-slate-900">{{ $distributor->contact_name ?: ($account->name ?? 'Sin contacto') }}</p>
                                    <p class="company-list__email break-all text-xs text-slate-500">{{ $distributor->contact_email ?: $account?->email }}</p>
                                    @if($distributor->phone)
                                        <p class="whitespace-nowrap text-xs">
                                            @if($whatsappUrl)
                                                <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="focus-ring rounded font-medium text-brand-dark hover:underline" title="Abrir WhatsApp">{{ $distributor->phone }}</a>
                                            @else
                                                <span class="text-slate-500">{{ $distributor->phone }}</span>
                                            @endif
                                        </p>
                                    @endif
                                    @unless($account)
                                        <p class="text-xs font-medium text-amber-800">Sin cuenta de acceso</p>
                                    @endunless
                                </td>
                                <td class="company-list__advisor">
                                    <form action="{{ route('admin.distributors.advisor.assign') }}" method="POST" class="company-list__desktop" data-quick-select>
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="distributor_ids[]" value="{{ $distributor->id }}">
                                        <select name="assign_advisor_id" class="company-advisor {{ $distributor->commercial_advisor_id ? '' : 'is-empty' }}" aria-label="Asesor de {{ $distributor->name }}" autocomplete="off">
                                            @if(! $distributor->commercialAdvisor?->is_active)
                                                <option value="" selected disabled>{{ $distributor->commercialAdvisor ? $distributor->commercialAdvisor->name.' (inactivo)' : 'Sin asesor' }}</option>
                                            @endif
                                            @foreach($activeAdvisors as $advisor)
                                                <option value="{{ $advisor->id }}" @selected($distributor->commercial_advisor_id === $advisor->id)>{{ $advisor->name }}</option>
                                            @endforeach
                                        </select>
                                        <p class="text-xs" data-quick-message aria-live="polite"></p>
                                    </form>
                                    <p class="company-list__phone text-xs {{ $distributor->commercialAdvisor ? 'text-slate-600' : 'font-medium text-amber-800' }}">{{ $distributor->commercialAdvisor ? 'Asesor: '.$distributor->commercialAdvisor->name : 'Sin asesor' }}</p>
                                </td>
                                <td class="company-list__tier"><x-ui.tier-badge :tier="$distributor->tier" size="sm" class="whitespace-nowrap" /></td>
                                <td class="company-list__orders">
                                    @if($ordersCount > 0)
                                        <a href="{{ route('admin.orders.index', ['distributor_id' => $distributor->id]) }}" class="focus-ring rounded font-medium tabular-nums text-slate-900 hover:underline">{{ number_format($ordersCount, 0, ',', '.') }}</a>
                                        <p class="text-xs text-slate-500">Último {{ $latestOrderAt?->format('d/m/Y') }}</p>
                                    @else
                                        <span class="whitespace-nowrap text-slate-500">Sin pedidos</span>
                                    @endif
                                </td>
                                <td class="company-list__actions">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ $editUrl }}" class="company-list__desktop company-list__open btn {{ $isPending ? 'btn-primary' : 'btn-secondary' }} whitespace-nowrap px-3 text-sm" aria-label="{{ $isPending ? 'Revisar solicitud de' : 'Abrir' }} {{ $distributor->name }}">{{ $isPending ? 'Revisar solicitud' : 'Abrir' }}</a>
                                        <details data-action-menu class="relative inline-block text-left">
                                            <summary class="product-row-action-icon cursor-pointer" aria-label="Más acciones de {{ $distributor->name }}"><x-ui.icon name="more" class="h-5 w-5" /></summary>
                                            <div class="absolute right-0 z-30 mt-1 w-52 rounded-xl border border-slate-200 bg-white p-1 shadow-panel">
                                                <a href="{{ $editUrl }}" class="action-item xl:hidden">{{ $isPending ? 'Revisar solicitud' : 'Abrir' }}</a>
                                                @if($whatsappUrl)
                                                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="action-item">Escribir por WhatsApp</a>
                                                @endif
                                                @if($ordersCount > 0)
                                                    <a href="{{ route('admin.orders.index', ['distributor_id' => $distributor->id]) }}" class="action-item">Ver pedidos</a>
                                                @endif
                                                <x-admin.distributors.tier-change-form :distributor="$distributor" />
                                                @unless($isPending)
                                                    <a href="{{ $editUrl }}#estado" class="action-item">{{ $distributor->isActive() ? 'Suspender' : 'Activar' }}</a>
                                                @endunless
                                                @if(! $account && $ordersCount === 0)
                                                    <form action="{{ route('admin.distributors.destroy', $distributor) }}" method="POST" data-confirm-danger data-confirm="¿Eliminar {{ $distributor->name }}? No se puede deshacer.">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="action-item action-item--danger">Eliminar</button>
                                                    </form>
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

            <form id="assign-advisor-form" action="{{ route('admin.distributors.advisor.assign') }}" method="POST" class="product-bulk" data-bulk-form data-loading-form hidden>
                @csrf
                @method('PATCH')
                <p class="text-sm text-slate-700">Seleccionadas: <strong class="text-slate-900" data-bulk-count>0</strong></p>
                <div class="flex flex-1 flex-wrap items-center justify-end gap-2">
                    <x-ui.select id="assign-advisor-id" name="assign_advisor_id" class="!w-56" aria-label="Asesor para las empresas seleccionadas" required>
                        <option value="">Elige un asesor</option>
                        @foreach($activeAdvisors as $advisor)
                            <option value="{{ $advisor->id }}">{{ $advisor->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <button type="submit" class="btn btn-primary" data-bulk-submit data-loading-label="Asignando…">Asignar asesor</button>
                </div>
            </form>

            <div class="mt-4">
                <x-ui.pagination :paginator="$distributors" />
            </div>
        @endif
    </section>
</x-app-layout>
