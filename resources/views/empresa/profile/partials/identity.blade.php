{{--
Legal name and NIT: read-only for the company; changes go through an admin.
Expects: $distributor, $identityRequest (latest one or null).
--}}
@php
    $identityErrors = $errors->getBag('identity');
    $waiting = $identityRequest?->isPending() ?? false;
@endphp
<x-ui.card>
    <h2 class="card-title">Identificación de la empresa</h2>
    <dl class="mt-3 grid gap-3 sm:grid-cols-2">
        <div>
            <dt class="text-sm text-slate-500">Razón Social</dt>
            <dd class="break-words font-semibold text-slate-900">{{ $distributor->name }}</dd>
        </div>
        <div>
            <dt class="text-sm text-slate-500">NIT</dt>
            <dd class="font-semibold text-slate-900">{{ $distributor->nit ?: 'Sin registrar' }}</dd>
        </div>
    </dl>

    @if($waiting)
        <div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-slate-800">
            <p class="font-semibold">Tu solicitud está en revisión</p>
            <p class="mt-1 break-words">Pediste cambiar a <strong>{{ $identityRequest->name }}</strong>, NIT <strong>{{ $identityRequest->nit }}</strong>. Te avisaremos por correo.</p>
        </div>
    @else
        @if($identityRequest?->status === \App\Modules\Company\Models\CompanyIdentityRequest::REJECTED)
            <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900">
                <p class="font-semibold">No aprobamos tu última solicitud</p>
                <p class="mt-1 break-words">{{ $identityRequest->review_note }}</p>
            </div>
        @endif

        <p class="mt-4 text-sm text-slate-600">Estos datos solo cambian con permiso del administrador.</p>
        <details class="mt-2" @if($identityErrors->any()) open @endif>
            <summary class="focus-ring inline-block cursor-pointer rounded text-sm font-semibold text-brand-dark hover:underline">Pedir un cambio</summary>
            <form method="POST" action="{{ route('empresa.profile.identity-request') }}" class="mt-3 grid gap-4 sm:grid-cols-2" data-loading-form>
                @csrf
                <div>
                    <label class="form-label" for="requested-name">Nueva Razón Social *</label>
                    <x-ui.input id="requested-name" name="requested_name" :value="old('requested_name', $distributor->name)" maxlength="120" required />
                    <x-input-error :messages="$identityErrors->get('requested_name')" />
                </div>
                <div>
                    <label class="form-label" for="requested-nit">Nuevo NIT *</label>
                    <x-ui.input id="requested-nit" name="requested_nit" :value="old('requested_nit', $distributor->nit)" inputmode="numeric" pattern="[0-9]+" title="Solo números, sin puntos ni guiones" maxlength="40" required />
                    <x-input-error :messages="$identityErrors->get('requested_nit')" />
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label" for="identity-reason">¿Por qué necesitas el cambio? *</label>
                    <x-ui.textarea id="identity-reason" name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</x-ui.textarea>
                    <x-input-error :messages="$identityErrors->get('reason')" />
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="btn btn-primary w-full justify-center sm:w-auto" data-loading-label="Enviando...">Enviar solicitud</button>
                </div>
            </form>
        </details>
    @endif
</x-ui.card>
