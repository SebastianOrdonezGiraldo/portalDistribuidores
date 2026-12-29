<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Sucursales" subtitle="Las direcciones donde recibes tus pedidos. Al confirmar cada pedido puedes elegir otra.">
            <x-slot name="actions">
                <a href="{{ route('empresa.branches.create') }}" class="btn btn-primary">Nueva sucursal</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @if($branches->isEmpty())
        <x-ui.empty-state-panel
            eyebrow="Direcciones de entrega"
            title="Aún no has creado sucursales"
            description="Registra una sucursal para guardar direcciones frecuentes y acelerar el proceso cuando tu empresa prepare nuevos pedidos."
        >
            <x-slot name="icon">
                <x-ui.icon name="branch" class="h-9 w-9" />
            </x-slot>
            <x-slot name="action">
                <a href="{{ route('empresa.branches.create') }}" class="btn btn-primary">Crear primera sucursal</a>
            </x-slot>
        </x-ui.empty-state-panel>
    @else
        @unless($branches->contains('is_default', true))
            <p class="mb-4 rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-700" data-no-default-branch>
                Tus pedidos usan la dirección de tu empresa{{ $distributor->address ? ': '.$distributor->address.($distributor->city ? ', '.$distributor->city : '') : '' }}.
                Si quieres recibir en una sucursal, elige &ldquo;Usar en mis pedidos&rdquo;.
            </p>
        @endunless
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($branches as $branch)
                <x-ui.card class="flex flex-col p-5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="truncate font-semibold text-slate-900">{{ $branch->name }}</p>
                                @if($branch->is_default)
                                    <x-ui.badge variant="brand" class="shrink-0">En tus pedidos</x-ui.badge>
                                @endif
                            </div>
                            @if($branch->address)
                                <p class="mt-1 text-sm text-slate-600">{{ $branch->address }}</p>
                            @endif
                            @if($branch->city)
                                <p class="text-sm text-slate-500">{{ $branch->city }}{{ $branch->department ? ', '.$branch->department : '' }}</p>
                            @endif
                            @if($branch->contact_name || $branch->phone)
                                <p class="mt-2 text-sm text-slate-600">Recibe {{ implode(' · ', array_filter([$branch->contact_name, $branch->phone])) }}</p>
                            @endif
                            @if(! $branch->address || ! $branch->city || ! $branch->department)
                                <a href="{{ route('empresa.branches.edit', $branch) }}" class="mt-2 inline-block text-sm font-semibold text-amber-800 underline underline-offset-2">Completa los datos de entrega</a>
                            @endif
                        </div>
                        <x-ui.action-menu>
                            <a href="{{ route('empresa.branches.edit', $branch) }}" class="action-item">Editar</a>
                            @if(!$branch->is_default)
                                <form method="POST" action="{{ route('empresa.branches.set-default', $branch) }}">
                                    @csrf @method('PATCH')
                                    <button type="submit" class="action-item">Usar en mis pedidos</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('empresa.branches.destroy', $branch) }}" data-confirm-danger data-confirm="¿Eliminar la sucursal &laquo;{{ $branch->name }}&raquo;?{{ $branch->is_default ? ' Tus pedidos usarán la dirección de tu empresa.' : '' }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="action-item action-item--danger">Eliminar</button>
                            </form>
                        </x-ui.action-menu>
                    </div>
                </x-ui.card>
            @endforeach
        </div>
    @endif
</x-app-layout>
