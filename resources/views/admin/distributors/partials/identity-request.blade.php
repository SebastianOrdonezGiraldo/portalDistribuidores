{{-- Pending legal name / NIT change. Expects: $identityRequest. --}}
<x-ui.card class="ring-2 ring-amber-300">
    <h2 class="card-title">Pide cambiar sus datos</h2>
    <p class="mt-1 text-sm text-slate-600">{{ $identityRequest->requester?->name ?? 'El cliente' }} · {{ $identityRequest->created_at->format('d/m/Y H:i') }}</p>

    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
        @foreach([
            'Razón Social' => [$identityRequest->previous_name, $identityRequest->name],
            'NIT' => [$identityRequest->previous_nit ?: 'Sin NIT', $identityRequest->nit],
        ] as $label => [$before, $after])
            <div>
                <dt class="text-slate-500">{{ $label }}</dt>
                @if($before === $after)
                    <dd class="mt-0.5 break-words text-slate-700">{{ $after }} (sin cambio)</dd>
                @else
                    <dd class="mt-0.5 break-words text-slate-500 line-through">{{ $before }}</dd>
                    <dd class="break-words text-base font-semibold text-slate-900">{{ $after }}</dd>
                @endif
            </div>
        @endforeach
    </dl>
    <p class="mt-3 break-words text-sm text-slate-700"><strong>Motivo:</strong> {{ $identityRequest->reason }}</p>

    <div class="mt-4 grid items-start gap-3 sm:grid-cols-2">
        <form method="POST" action="{{ route('admin.distributors.identity-requests.approve', $identityRequest) }}" data-confirm="¿Aprobar? La empresa quedará como {{ $identityRequest->name }}, NIT {{ $identityRequest->nit }}.">
            @csrf
            <button type="submit" class="btn btn-primary w-full justify-center">Aprobar cambio</button>
        </form>
        <details @if($errors->has('review_note')) open @endif>
            <summary class="btn btn-secondary w-full cursor-pointer justify-center">Rechazar</summary>
            <form method="POST" action="{{ route('admin.distributors.identity-requests.reject', $identityRequest) }}" class="mt-3 space-y-2" data-loading-form>
                @csrf
                <label class="form-label" for="review-note">Motivo (el cliente lo recibirá por correo)</label>
                <x-ui.textarea id="review-note" name="review_note" rows="2" maxlength="500" required placeholder="Ejemplo: envíanos el RUT actualizado">{{ old('review_note') }}</x-ui.textarea>
                <x-input-error :messages="$errors->get('review_note')" />
                <button type="submit" class="btn btn-danger w-full justify-center">Enviar rechazo</button>
            </form>
        </details>
    </div>
</x-ui.card>
