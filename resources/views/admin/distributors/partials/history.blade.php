{{-- Who changed what in the company. Expects: $distributor, $history (DistributorChange, newest first). --}}
<x-ui.card class="p-5">
    <h2 class="card-title">Historial</h2>
    @if($history->isEmpty())
        <p class="mt-2 text-sm text-slate-600">Aquí verás quién cambia el estado, el nivel, el asesor, la Razón Social o el NIT.</p>
    @else
        <ul class="mt-2 divide-y divide-slate-100">
            @foreach($history as $change)
                <li class="py-2 text-sm">
                    <p class="break-words">
                        <span class="text-slate-500">{{ $change->label() }}:</span>
                        <span class="text-slate-500 line-through">{{ $change->previous_value ?? 'Sin dato' }}</span>
                        <span aria-hidden="true">→</span><span class="sr-only">pasa a</span>
                        <span class="font-semibold text-slate-900">{{ $change->new_value ?? 'Sin dato' }}</span>
                    </p>
                    @if($change->note)
                        <p class="break-words text-slate-700">{{ $change->note }}</p>
                    @endif
                    <p class="text-xs text-slate-500">{{ $change->user_name ?? 'Sistema' }} · {{ $change->created_at->format('d/m/Y H:i') }}</p>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>
