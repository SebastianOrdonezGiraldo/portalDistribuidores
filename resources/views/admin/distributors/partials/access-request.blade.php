{{-- Company waiting for approval. Expects: $distributor, $advisors. --}}
<x-ui.card class="ring-2 ring-amber-300">
    <h2 class="card-title">Pide acceso al portal</h2>
    <p class="mt-1 text-sm text-slate-600">Solicitud del {{ $distributor->created_at?->format('d/m/Y H:i') }}</p>

    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
        @foreach([
            'Empresa' => $distributor->name,
            'NIT' => $distributor->nit,
            'Contacto' => $distributor->contact_name,
            'Ciudad' => $distributor->city,
            'Teléfono' => $distributor->phone,
            'Correo' => $distributor->contact_email,
        ] as $label => $detail)
            <div>
                <dt class="text-slate-500">{{ $label }}</dt>
                <dd class="mt-0.5 break-words font-medium text-slate-900">{{ $detail ?: 'Sin dato' }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="mt-5 grid items-end gap-3 border-t border-slate-200 pt-4 sm:grid-cols-2">
        <form method="POST" action="{{ route('admin.distributors.status', $distributor) }}" class="space-y-2" data-loading-form>
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" value="active">
            <label class="form-label" for="approve-advisor">Asesor que la atenderá</label>
            <x-ui.select id="approve-advisor" name="commercial_advisor_id" required>
                <option value="">Elige un asesor</option>
                @foreach($advisors->where('is_active', true) as $advisor)
                    <option value="{{ $advisor->id }}" @selected($distributor->commercial_advisor_id === $advisor->id)>{{ $advisor->name }}</option>
                @endforeach
            </x-ui.select>
            <button type="submit" class="btn btn-primary w-full justify-center" data-loading-label="Aprobando...">{{ $distributor->user?->is_active ? 'Aprobar y avisar al cliente' : 'Aprobar' }}</button>
        </form>
        <details @if($errors->has('rejection_reason')) open @endif>
            <summary class="btn btn-secondary w-full cursor-pointer justify-center">Rechazar</summary>
            <form method="POST" action="{{ route('admin.distributors.status', $distributor) }}" class="mt-3 space-y-2" data-loading-form>
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="rejected">
                <label class="form-label" for="rejection-reason">Motivo (el cliente lo recibirá por correo)</label>
                <x-ui.textarea id="rejection-reason" name="rejection_reason" rows="2" maxlength="500" required placeholder="Ejemplo: el NIT no coincide con el RUT">{{ old('rejection_reason') }}</x-ui.textarea>
                <x-input-error :messages="$errors->get('rejection_reason')" />
                <button type="submit" class="btn btn-danger w-full justify-center" data-loading-label="Enviando...">Enviar rechazo</button>
            </form>
        </details>
    </div>
</x-ui.card>
