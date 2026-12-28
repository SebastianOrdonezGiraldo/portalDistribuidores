{{--
View contract:
- Source: App\Modules\Company\Http\Controllers\CompanyOrderController::index.
- Expects: $orders paginator, $filters, $statusOptions, $statusSummary, $groupSummary and $metrics.
- Owns: composition of reusable order-history presentation components.
- Notes: distributor scoping, status values and transition rules remain in backend policies/services.
--}}
<x-app-layout>
    @php
        $activeFiltersCount = collect([
            $filters['q'],
            $filters['status'],
            $filters['date_from'],
            $filters['date_to'],
        ])->filter(fn ($value) => filled($value))->count()
            + (($filters['group'] ?? 'all') !== 'all' ? 1 : 0);
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Mis pedidos">
            <x-slot name="meta">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="stat-pill">{{ number_format($metrics['total'], 0, ',', '.') }} {{ (int) $metrics['total'] === 1 ? 'pedido' : 'pedidos' }}</span>
                    <span class="stat-pill">${{ number_format($metrics['amount'], 0, ',', '.') }} acumulado</span>
                </div>
            </x-slot>
            <x-slot name="actions">
                <a href="{{ route('catalog.index') }}" class="btn btn-primary justify-center">Hacer un pedido</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <x-orders.filters-bar
        :filters="$filters"
        :status-options="$statusOptions"
        :active-filters-count="$activeFiltersCount"
    />

    <x-ui.card padding="none" class="mt-4 overflow-hidden">
        <div class="px-4 pt-4 sm:px-5 sm:pt-5">
            <x-orders.status-tabs :group-summary="$groupSummary" :filters="$filters" />
        </div>

        @if($orders->isEmpty())
            <div class="p-4 sm:p-5">
                <x-ui.empty-state-panel
                    class="border-0 shadow-none"
                    eyebrow="Historial comercial"
                    :title="$activeFiltersCount > 0 ? 'No encontramos pedidos con esos filtros' : 'Tu historial de pedidos aún está vacío'"
                    :description="$activeFiltersCount > 0 ? 'Prueba con otra búsqueda, cambia el estado o amplía el rango de fechas.' : 'Cuando generes cotizaciones o pedidos, aquí podrás revisar su estado y trazabilidad completa.'"
                >
                    <x-slot name="icon">
                        <x-ui.icon name="order" class="h-9 w-9" />
                    </x-slot>
                    <x-slot name="action">
                        @if($activeFiltersCount > 0)
                            <a href="{{ route('empresa.orders.index') }}" class="btn btn-secondary">Limpiar filtros</a>
                        @else
                            <a href="{{ route('catalog.index') }}" class="btn btn-primary">Hacer mi primer pedido</a>
                        @endif
                    </x-slot>
                </x-ui.empty-state-panel>
            </div>
        @else
            <div class="space-y-3 bg-slate-50/60 p-3 sm:p-5" aria-live="polite">
                @foreach($orders as $order)
                    <x-orders.card :order="$order" />
                @endforeach
            </div>

            <div class="border-t border-slate-200 px-4 py-4 sm:px-5">
                {{ $orders->withQueryString()->links() }}
            </div>
        @endif
    </x-ui.card>
</x-app-layout>
