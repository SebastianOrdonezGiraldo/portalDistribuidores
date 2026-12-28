{{--
Partial of admin/products/index: result of the last ContaPyme sync.
- Expects: $contapymeSyncStatus (ContaPymeSyncState::status()) and $contapymeSyncHealth
  (ContaPymeSyncHealth::summary() while the automatic sync runs, null otherwise).
--}}
@php
    $contapymeSyncStatus = $contapymeSyncStatus ?? null;
    $contapymeSyncHealth = $contapymeSyncHealth ?? null;
    $contapymeSyncState = $contapymeSyncStatus['state'] ?? null;
    $contapymeSyncErrorCount = (int) ($contapymeSyncStatus['error_count'] ?? 0);
    $contapymeSyncErrorGroups = is_array($contapymeSyncStatus['error_groups'] ?? null)
        ? $contapymeSyncStatus['error_groups']
        : [];
    $contapymeSyncErrorDetails = is_array($contapymeSyncStatus['error_details'] ?? null)
        ? $contapymeSyncStatus['error_details']
        : [];
    $contapymeSyncRemainingErrors = max(0, $contapymeSyncErrorCount - count($contapymeSyncErrorDetails));
    $contapymeSyncUnmappedCount = (int) ($contapymeSyncStatus['unmapped_count'] ?? 0);
    $contapymeSyncUnmappedDetails = is_array($contapymeSyncStatus['unmapped_details'] ?? null)
        ? $contapymeSyncStatus['unmapped_details']
        : [];
    $contapymeSyncRemainingUnmapped = max(0, $contapymeSyncUnmappedCount - count($contapymeSyncUnmappedDetails));
    $contapymeSyncVariant = match ($contapymeSyncState) {
        'completed' => $contapymeSyncErrorCount > 0 ? 'warning' : 'success',
        'failed', 'blocked' => 'danger',
        default => 'info',
    };
    $contapymeSyncTitle = match ($contapymeSyncState) {
        'queued' => 'Sincronización en cola',
        'running' => 'Sincronización en curso',
        'completed' => 'Última sincronización completada',
        'failed' => 'Última sincronización falló',
        'blocked' => 'Sincronización bloqueada',
        default => 'Sincronización ContaPyme',
    };
    // All good: one line. Anything to look at: the full message.
    $contapymeSyncIsQuiet = $contapymeSyncState === 'completed' && $contapymeSyncErrorCount === 0;
    $contapymeSyncMissing = $contapymeSyncHealth['missing'] ?? $contapymeSyncUnmappedCount;
    $contapymeSyncLine = match (true) {
        $contapymeSyncHealth !== null => $contapymeSyncHealth['healthy'] ? $contapymeSyncHealth['detail'] : $contapymeSyncHealth['title'].'.',
        filled($contapymeSyncStatus['completed_at'] ?? null) => 'Última sincronización '.\Illuminate\Support\Carbon::parse($contapymeSyncStatus['completed_at'])->diffForHumans().'.',
        default => $contapymeSyncStatus['message'] ?? '',
    };
@endphp

@if($contapymeSyncHealth || ($contapymeSyncStatus && $contapymeSyncIsQuiet))
    <p class="mt-3 text-xs {{ ($contapymeSyncHealth['healthy'] ?? true) ? 'text-slate-500' : 'font-medium text-amber-800' }}">
        {{ $contapymeSyncLine }}
        @if($contapymeSyncMissing > 0)
            <a href="{{ route('admin.products.index', ['stock' => 'missing_contapyme']) }}" class="focus-ring rounded font-medium text-brand-dark hover:underline">{{ $contapymeSyncMissing === 1 ? '1 producto no está en ContaPyme' : $contapymeSyncMissing.' productos no están en ContaPyme' }}</a>
        @endif
    </p>
@elseif($contapymeSyncStatus)
        <x-ui.alert :variant="$contapymeSyncVariant" :title="$contapymeSyncTitle" class="mt-3">
            <p>{{ $contapymeSyncStatus['message'] }}</p>
            @if($contapymeSyncStatus['summary'])
                <p class="mt-1 text-xs font-semibold">{{ $contapymeSyncStatus['summary'] }}</p>
            @endif

            @if($contapymeSyncErrorCount > 0)
                <div class="mt-3 rounded-xl border border-current/15 bg-white/50 p-3">
                    <p class="text-xs font-semibold uppercase tracking-wide">
                        Detalles del error: {{ $contapymeSyncErrorCount }}
                        {{ $contapymeSyncErrorCount === 1 ? 'error' : 'errores' }}
                    </p>

                    @if($contapymeSyncErrorGroups !== [])
                        <div class="mt-2 space-y-1 text-xs">
                            @foreach($contapymeSyncErrorGroups as $errorGroup)
                                <p>
                                    <strong>{{ (int) ($errorGroup['count'] ?? 0) }}x</strong>
                                    {{ $errorGroup['message'] ?? 'Error no especificado' }}
                                </p>
                            @endforeach
                        </div>
                    @endif

                    @if($contapymeSyncErrorDetails !== [])
                        <details class="mt-3 rounded-lg border border-current/15 bg-white/40 p-2">
                            <summary class="cursor-pointer text-xs font-semibold">
                                Ver primeros {{ count($contapymeSyncErrorDetails) }} errores
                            </summary>
                            <ul class="mt-2 space-y-1 text-xs">
                                @foreach($contapymeSyncErrorDetails as $errorDetail)
                                    @php
                                        $errorPhase = match ($errorDetail['phase'] ?? 'desconocida') {
                                            'consulta_masiva' => 'Consulta masiva',
                                            'validacion_sku' => 'Validación de SKU',
                                            'consulta_stock' => 'Consulta de stock',
                                            'persistencia_local' => 'Guardado local',
                                            'job' => 'Job de sincronización',
                                            default => (string) ($errorDetail['phase'] ?? 'Fase desconocida'),
                                        };
                                    @endphp
                                    <li>
                                        <strong>{{ $errorPhase }}</strong>
                                        @if(filled($errorDetail['sku'] ?? null))
                                            · SKU {{ $errorDetail['sku'] }}
                                        @endif
                                        : {{ $errorDetail['message'] ?? 'Error no especificado' }}
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif

                    @if($contapymeSyncRemainingErrors > 0)
                        <p class="mt-2 text-xs">
                            Se muestran los primeros {{ count($contapymeSyncErrorDetails) }}.
                            Los otros {{ $contapymeSyncRemainingErrors }} quedaron registrados en los logs del sistema.
                        </p>
                    @else
                        <p class="mt-2 text-xs">El detalle completo quedó registrado en los logs del sistema.</p>
                    @endif
                </div>
            @endif

            @if($contapymeSyncUnmappedCount > 0)
                <div class="mt-3 rounded-xl border border-amber-300/60 bg-amber-50/70 p-3 text-amber-950">
                    <p class="text-xs font-semibold uppercase tracking-wide">
                        Productos sin mapeo ContaPyme: {{ $contapymeSyncUnmappedCount }}
                    </p>
                    <p class="mt-1 text-xs">No se modificó su stock porque no existe un <code>irecurso</code> explícito y validado.</p>
                    @if($contapymeSyncUnmappedDetails !== [])
                        <ul class="mt-2 space-y-1 text-xs">
                            @foreach($contapymeSyncUnmappedDetails as $unmappedDetail)
                                <li>
                                    @if(filled($unmappedDetail['sku'] ?? null))
                                        SKU {{ $unmappedDetail['sku'] }} ·
                                    @endif
                                    {{ $unmappedDetail['message'] ?? 'Mapeo pendiente de revisión.' }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if($contapymeSyncRemainingUnmapped > 0)
                        <p class="mt-2 text-xs">Los otros {{ $contapymeSyncRemainingUnmapped }} quedaron registrados en los logs del sistema.</p>
                    @endif
                </div>
            @endif
        </x-ui.alert>
@endif
