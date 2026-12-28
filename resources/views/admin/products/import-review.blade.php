{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\ProductImportController::review.
- Expects: $plan (ProductBulkImportService::preview), $rows grouped by action, $token, $defaultAction.
- Owns: what each row would do. Only what is shown here gets applied (fingerprint).
--}}
<x-app-layout>
    @php
        $failed = $rows->get('error', collect());
        $updates = $rows->get('update', collect());
        $creates = $rows->get('create', collect());
        $unchanged = $rows->get('unchanged', collect())->count();
        $changes = $updates->count() + $creates->count();
        // What needs a second look goes first.
        $pending = $updates->concat($creates)->sortByDesc(fn ($row) => count($row['notices']) > 0)->values();
        $withNotices = $pending->filter(fn ($row) => count($row['notices']) > 0)->count();
        $visible = 300;
        $products = fn (int $total) => number_format($total, 0, ',', '.').($total === 1 ? ' producto' : ' productos');
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Revisa antes de importar" subtitle="Todavía no se ha cambiado nada." />
    </x-slot>

    <div class="import-summary">
        <div class="min-w-0 text-sm text-slate-700">
            <p class="text-base font-semibold text-slate-950">
                @if($changes === 0)
                    No hay cambios para aplicar
                @else
                    {{ collect([$updates->isNotEmpty() ? $products($updates->count()).' por actualizar' : null, $creates->isNotEmpty() ? $products($creates->count()).' por crear' : null])->filter()->implode(' · ') }}
                @endif
            </p>
            <p class="mt-0.5">
                {{ collect([
                    $withNotices > 0 ? $withNotices.' para mirar con cuidado' : null,
                    $failed->isNotEmpty() ? ($failed->count() === 1 ? '1 fila con error' : $failed->count().' filas con error').', no se importan' : null,
                    $unchanged > 0 ? $unchanged.' sin cambios' : null,
                ])->filter()->implode(' · ') }}
            </p>
            @if($plan['ignored_columns'] !== [])
                <p class="mt-0.5 text-xs text-slate-500">Columnas que no se usan: {{ implode(', ', $plan['ignored_columns']) }}</p>
            @endif
        </div>
        <div class="flex flex-none gap-2">
            <a href="{{ route('admin.products.import.create') }}" class="btn btn-secondary flex-1 justify-center">Subir otro</a>
            @if($changes > 0)
                <form action="{{ route('admin.products.import.apply', ['token' => $token]) }}" method="POST" class="flex-1" data-loading-form>
                    @csrf
                    <input type="hidden" name="action" value="{{ $defaultAction }}">
                    <input type="hidden" name="fingerprint" value="{{ $plan['fingerprint'] }}">
                    <button type="submit" class="btn btn-primary w-full justify-center whitespace-nowrap" data-loading-label="Aplicando…">
                        Aplicar {{ $changes === 1 ? '1 cambio' : number_format($changes, 0, ',', '.').' cambios' }}
                    </button>
                </form>
            @endif
        </div>
    </div>

    @if($failed->isNotEmpty())
        <x-ui.card class="mt-4 border-red-200 p-4">
            <h2 class="text-sm font-semibold text-red-800">Filas con error</h2>
            <ul class="mt-2 divide-y divide-slate-100 text-sm">
                @foreach($failed->take($visible) as $row)
                    <li class="py-2">
                        <span class="text-slate-500">Fila {{ $row['row'] }}</span>
                        @if($row['sku'] !== '')<span class="font-medium text-slate-900">· {{ $row['sku'] }}</span>@endif
                        <span class="block text-slate-700">{{ $row['error'] }}</span>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    @if($pending->isNotEmpty())
        <x-ui.card class="mt-4 p-4">
            <h2 class="text-sm font-semibold text-slate-900">Cambios</h2>
            <ul class="mt-2 divide-y divide-slate-100">
                @foreach($pending->take($visible) as $row)
                    <li class="import-row">
                        <div class="min-w-0">
                            <p class="font-medium text-slate-900">{{ $row['name'] }}</p>
                            <p class="text-xs text-slate-500">{{ $row['sku'] }}@if($row['action'] === 'create') · <strong class="text-brand-dark">Nuevo</strong>@endif</p>
                        </div>
                        <div class="min-w-0 space-y-0.5 text-sm">
                            @foreach($row['changes'] as $change)
                                <p class="break-words">
                                    <span class="text-slate-500">{{ $change['label'] }}:</span>
                                    @if($change['from'] !== null)
                                        <span class="tabular-nums text-slate-500 line-through">{{ $change['from'] }}</span>
                                        <span aria-hidden="true">→</span><span class="sr-only">pasa a</span>
                                    @endif
                                    <span class="font-semibold tabular-nums text-slate-900">{{ $change['to'] }}</span>
                                </p>
                            @endforeach
                            @foreach($row['notices'] as $notice)
                                <p class="font-medium text-amber-800">{{ $notice }}</p>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
            @if($pending->count() > $visible)
                <p class="mt-3 text-sm text-slate-600">Y {{ number_format($pending->count() - $visible, 0, ',', '.') }} más que también se aplican.</p>
            @endif
        </x-ui.card>
    @endif
</x-app-layout>
