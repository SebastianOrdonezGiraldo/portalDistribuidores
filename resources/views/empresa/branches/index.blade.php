<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Sucursales y Direcciones" subtitle="Gestiona las direcciones de entrega de tu empresa. Tus pedidos usan la predeterminada y puedes elegir otra al confirmar.">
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
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($branches as $branch)
                <x-ui.card class="flex flex-col p-5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="truncate font-semibold text-slate-900">{{ $branch->name }}</p>
                                @if($branch->is_default)
                                    <span class="badge badge-violet flex-shrink-0 text-xs">Predeterminada</span>
                                @endif
                            </div>
                            @if($branch->address)
                                <p class="mt-1 text-sm text-slate-600">{{ $branch->address }}</p>
                            @endif
                            @if($branch->city)
                                <p class="text-sm text-slate-500">{{ $branch->city }}{{ $branch->department ? ', '.$branch->department : '' }}</p>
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
                                    <button type="submit" class="action-item">Marcar como predeterminada</button>
                                </form>
                                <form method="POST" action="{{ route('empresa.branches.destroy', $branch) }}" data-confirm="¿Eliminar la sucursal &laquo;{{ $branch->name }}&raquo;?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="action-item action-item--danger">Eliminar</button>
                                </form>
                            @endif
                        </x-ui.action-menu>
                    </div>
                </x-ui.card>
            @endforeach
        </div>
    @endif
</x-app-layout>
