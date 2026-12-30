{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\UserAdminController::index.
- Expects: $users paginator (distributor, orders_count), $filters, $tabs, $invitationDates (email => date).
- Owns: list of access accounts. What can be done with each one lives in components/admin/users.
- Styles: resources/css/admin/access-accounts.css turns each row into a short one on phones, where the row opens the account.
--}}
<x-app-layout>
    @php
        $tabLabels = ['all' => 'Todas', 'admins' => 'Administradores', 'clients' => 'Clientes', 'unconfirmed' => 'Sin confirmar', 'inactive' => 'Desactivadas'];
        $searchQuery = array_filter(['q' => $filters['q'], 'sort' => $filters['sort'] === 'newest' ? null : $filters['sort']]);
        $hasFilters = filled($filters['q']) || filled($filters['role']) || filled($filters['state']);
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Cuentas de acceso" subtitle="Quién puede entrar al portal: tu equipo y los clientes.">
            <x-slot name="actions">
                <a href="{{ route('admin.users.create') }}" class="btn btn-primary justify-center">Nueva cuenta de acceso</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <nav class="order-tabs" aria-label="Filtrar cuentas">
        @foreach($tabs as $key => $tab)
            @continue($tab['count'] === 0 && ! $tab['current'] && $key !== 'all')
            <a href="{{ route('admin.users.index', array_merge($searchQuery, $tab['filters'])) }}"
               class="btn {{ $tab['current'] ? 'btn-primary' : 'btn-secondary' }} !px-3 !py-1.5 text-xs"
               @if($tab['current']) aria-current="page" @endif>
                {{ $tabLabels[$key] }} <span class="ml-1 opacity-80">{{ number_format($tab['count'], 0, ',', '.') }}</span>
            </a>
        @endforeach
    </nav>

    <x-ui.filter-bar method="GET" action="{{ route('admin.users.index') }}" class="mt-3 !p-4">
        @foreach(['role', 'state'] as $filter)
            @if(filled($filters[$filter]))
                <input type="hidden" name="{{ $filter }}" value="{{ $filters[$filter] }}">
            @endif
        @endforeach
        <div class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-3 md:grid-cols-[minmax(0,1fr)_14rem_auto]">
            <div>
                <label class="form-label" for="users-q">Buscar</label>
                <x-ui.input id="users-q" name="q" :value="$filters['q']" placeholder="Nombre, correo o empresa" />
            </div>
            <div class="order-last col-span-2 md:order-none md:col-span-1">
                <label class="form-label" for="users-sort">Orden</label>
                <x-ui.select id="users-sort" name="sort" onchange="this.form.requestSubmit()">
                    @foreach(['newest' => 'Más recientes', 'oldest' => 'Más antiguas', 'name' => 'Nombre A-Z', 'last_login' => 'Última entrada'] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <x-ui.button type="submit" variant="primary" class="justify-center">Buscar</x-ui.button>
        </div>
    </x-ui.filter-bar>

    <p class="mt-4 text-sm text-slate-600">
        <strong class="text-slate-900">{{ $users->total() === 1 ? '1 cuenta' : number_format($users->total(), 0, ',', '.').' cuentas' }}</strong>
        @if($hasFilters)
            · <a href="{{ route('admin.users.index') }}" class="focus-ring rounded font-medium text-brand-dark hover:underline">Quitar filtros</a>
        @endif
    </p>

    <section class="mt-3">
        @if($users->isEmpty())
            <x-ui.empty-state title="No se encontraron cuentas" description="Prueba con otra búsqueda o quita los filtros.">
                <x-slot name="action">
                    <a href="{{ route('admin.users.index') }}" class="btn btn-primary">Ver todas las cuentas</a>
                </x-slot>
            </x-ui.empty-state>
        @else
            <div class="table-wrap account-list">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Persona</th>
                            <th>Empresa</th>
                            <th>Acceso</th>
                            <th>Última entrada</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $user)
                            @php
                                $isMe = $user->is(auth()->user());
                                $editUrl = route('admin.users.edit', $user);
                                $invitationSentAt = $invitationDates[$user->email] ?? null;
                            @endphp
                            <tr>
                                <td class="account-list__person">
                                    <a href="{{ $editUrl }}" class="account-list__link focus-ring rounded font-medium text-slate-900 hover:underline">{{ $user->name }}</a>@if($isMe) <span class="text-xs text-slate-500">(tú)</span>@endif
                                    <p class="break-all text-xs text-slate-500">{{ $user->email }}</p>
                                </td>
                                <td class="account-list__company text-sm">
                                    @if($user->isAdmin())
                                        <span class="font-medium text-brand-dark">Administrador</span>
                                    @elseif($user->distributor)
                                        <span class="text-slate-700">{{ $user->distributor->name }}</span>
                                    @else
                                        <span class="font-medium text-amber-800">Sin empresa</span>
                                    @endif
                                </td>
                                <td class="account-list__state"><x-admin.users.state :user="$user" :invitation-sent-at="$invitationSentAt" /></td>
                                <td class="account-list__login whitespace-nowrap text-sm">
                                    @if($user->last_login_at)
                                        <span class="text-slate-700" title="{{ $user->last_login_at->format('d/m/Y H:i') }}">{{ ucfirst($user->last_login_at->diffForHumans()) }}</span>
                                    @else
                                        <span class="text-slate-500">Sin registro</span>
                                    @endif
                                </td>
                                <td class="account-list__actions">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ $editUrl }}" class="account-list__open btn btn-secondary px-3 text-sm" aria-label="Abrir la cuenta de {{ $user->name }}">Abrir</a>
                                        <details data-action-menu class="relative inline-block text-left">
                                            <summary class="product-row-action-icon cursor-pointer" aria-label="Más acciones de {{ $user->name }}"><x-ui.icon name="more" class="h-5 w-5" /></summary>
                                            <div class="absolute right-0 z-30 mt-1 w-56 rounded-xl border border-slate-200 bg-white p-1 shadow-panel">
                                                <a href="{{ $editUrl }}" class="action-item md:hidden">Abrir</a>
                                                @if($user->distributor)
                                                    <a href="{{ route('admin.distributors.edit', $user->distributor) }}" class="action-item">Ver empresa</a>
                                                @endif
                                                @unless($isMe)
                                                    <x-admin.users.link-form :user="$user" :invitation-sent-at="$invitationSentAt" class="action-item" />
                                                    <x-admin.users.access-form :user="$user" class="action-item" />
                                                    @if($user->orders_count === 0)
                                                        <x-admin.users.delete-form :user="$user" class="action-item action-item--danger" />
                                                    @endif
                                                @endunless
                                            </div>
                                        </details>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                <x-ui.pagination :paginator="$users" />
            </div>
        @endif
    </section>
</x-app-layout>
