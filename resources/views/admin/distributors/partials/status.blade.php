{{-- Suspend, reactivate or approve after a rejection. Expects: $distributor, $advisors, $ordersInProgress. --}}
@php
    $isSuspended = $distributor->status === \App\Modules\Shared\Enums\DistributorStatus::Suspended;
    $hears = (bool) $distributor->user?->is_active;
@endphp
<x-ui.card id="estado" class="scroll-mt-24 p-5">
    <h2 class="card-title">Acceso al portal</h2>
    <x-input-error :messages="$errors->get('status')" class="mt-2" />

    @if($distributor->isActive())
        <p class="mt-2 text-sm text-slate-600">Puede entrar, ver sus precios y hacer pedidos.</p>
        <details class="mt-3" @if($errors->has('suspension_note')) open @endif>
            <summary class="btn btn-secondary w-full cursor-pointer justify-center">Suspender</summary>
            <form method="POST" action="{{ route('admin.distributors.status', $distributor) }}" class="mt-3 space-y-3" data-loading-form>
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="suspended">
                <ul class="list-disc space-y-1 pl-4 text-sm text-slate-700">
                    <li>No podrá entrar al portal.</li>
                    <li>{{ match (true) {
                        $ordersInProgress === 0 => 'No tiene pedidos en curso.',
                        $ordersInProgress === 1 => 'Tiene 1 pedido en curso: sigue abierto y deberás atenderlo o cancelarlo.',
                        default => "Tiene {$ordersInProgress} pedidos en curso: siguen abiertos y deberás atenderlos o cancelarlos.",
                    } }}</li>
                    <li>No le enviaremos ningún correo.</li>
                </ul>
                <div>
                    <label class="form-label" for="suspension-note">Motivo interno (opcional)</label>
                    <x-ui.textarea id="suspension-note" name="suspension_note" rows="2" maxlength="500">{{ old('suspension_note') }}</x-ui.textarea>
                    <x-input-error :messages="$errors->get('suspension_note')" />
                </div>
                <button type="submit" class="btn btn-danger w-full justify-center" data-loading-label="Suspendiendo…">Suspender empresa</button>
            </form>
        </details>
    @else
        <p class="mt-2 text-sm text-slate-600">{{ $isSuspended ? 'Está suspendida: no puede entrar al portal.' : 'Su solicitud fue rechazada: no puede entrar al portal.' }}</p>
        <form method="POST" action="{{ route('admin.distributors.status', $distributor) }}" class="mt-3 space-y-3" data-loading-form>
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" value="active">
            <div>
                <label class="form-label" for="activate-advisor">Asesor que la atenderá</label>
                <x-ui.select id="activate-advisor" name="commercial_advisor_id" required>
                    <option value="">Elige un asesor</option>
                    @foreach($advisors->where('is_active', true) as $advisor)
                        <option value="{{ $advisor->id }}" @selected($distributor->commercial_advisor_id === $advisor->id)>{{ $advisor->name }}</option>
                    @endforeach
                </x-ui.select>
            </div>
            <p class="text-sm text-slate-700">
                @if($hears)
                    {{ $isSuspended ? 'Le avisaremos por correo que su acceso está activo de nuevo.' : 'Le avisaremos por correo que su cuenta fue activada.' }}
                @else
                    No tiene una cuenta activa, así que nadie recibirá correo.
                @endif
            </p>
            <button type="submit" class="btn btn-primary w-full justify-center" data-loading-label="Activando…">{{ $isSuspended ? 'Reactivar empresa' : 'Aprobar empresa' }}</button>
        </form>
    @endif
</x-ui.card>
