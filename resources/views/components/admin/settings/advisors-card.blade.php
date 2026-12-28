@props([
    'advisors',
])

{{-- One form per advisor; each has its own error bag (see SaveCommercialAdvisorRequest). --}}
<x-ui.card class="p-5" id="asesores">
    <h2 class="card-title">Asesores comerciales</h2>
    <p class="mt-1 text-sm text-slate-600">
        Cada empresa tiene un asesor, sin importar su nivel. Se asigna desde
        <a href="{{ route('admin.distributors.index') }}" class="font-medium text-brand-700 underline">Distribuidores</a>.
    </p>

    <div class="mt-5 space-y-4">
        @foreach([...$advisors, null] as $advisor)
            @php
                $key = $advisor->id ?? 'new';
                $bag = $errors->getBag('advisor_'.$key);
                $value = fn (string $field) => $bag->any() ? old($field) : ($advisor?->{$field} ?? '');
                $clients = (int) ($advisor->active_distributors_count ?? 0);
            @endphp

            <div class="rounded-xl border border-slate-200 p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-slate-900">{{ $advisor->name ?? 'Nuevo asesor' }}</h3>
                    @if($advisor)
                        <a href="{{ route('admin.distributors.index', ['advisor' => $advisor->id]) }}" class="text-xs text-slate-600 underline">
                            {{ $clients === 1 ? '1 cliente activo' : number_format($clients).' clientes activos' }}
                        </a>
                    @endif
                </div>

                <form id="advisor-form-{{ $key }}"
                      action="{{ $advisor ? route('admin.settings.commerce.advisors.update', $advisor) : route('admin.settings.commerce.advisors.store') }}"
                      method="POST"
                      data-loading-form
                      class="mt-3 grid gap-3 sm:grid-cols-3">
                    @csrf
                    @if($advisor)
                        @method('PATCH')
                    @endif

                    <div>
                        <label class="form-label" for="advisor-{{ $key }}-name">Nombre</label>
                        <x-ui.input id="advisor-{{ $key }}-name" name="name" :value="$value('name')" maxlength="120" required />
                        <x-input-error :messages="$bag->get('name')" />
                    </div>

                    <div>
                        <label class="form-label" for="advisor-{{ $key }}-email">Correo para recibir pedidos</label>
                        <x-ui.input id="advisor-{{ $key }}-email" name="email" type="email" :value="$value('email')" maxlength="120" required />
                        <x-input-error :messages="$bag->get('email')" />
                    </div>

                    <div>
                        <label class="form-label" for="advisor-{{ $key }}-whatsapp">WhatsApp</label>
                        <x-ui.input id="advisor-{{ $key }}-whatsapp" name="whatsapp" type="tel" inputmode="tel" :value="$value('whatsapp')" maxlength="30" placeholder="+57 300 123 4567" required />
                        <x-input-error :messages="$bag->get('whatsapp')" />
                    </div>

                    <div class="sm:col-span-3">
                        <label class="form-label" for="advisor-{{ $key }}-meta">ID del número en Meta (opcional)</label>
                        <x-ui.input id="advisor-{{ $key }}-meta" name="whatsapp_phone_number_id" inputmode="numeric" :value="$value('whatsapp_phone_number_id')" maxlength="40" />
                        <p class="form-help">Permite enviar avisos automáticos por WhatsApp desde este número. Sin él, sus clientes solo reciben correo.</p>
                        <x-input-error :messages="$bag->get('whatsapp_phone_number_id')" />
                    </div>
                </form>

                <div class="mt-3 flex flex-wrap justify-end gap-2">
                    @if($advisor)
                        <form action="{{ route('admin.settings.commerce.advisors.active', $advisor) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $advisor->is_active ? 0 : 1 }}">
                            <button type="submit" class="btn btn-secondary">{{ $advisor->is_active ? 'Desactivar' : 'Activar' }}</button>
                        </form>
                    @endif
                    <button type="submit" form="advisor-form-{{ $key }}" class="btn btn-primary" data-loading-label="Guardando...">
                        {{ $advisor ? 'Guardar' : 'Crear asesor' }}
                    </button>
                </div>
            </div>
        @endforeach
    </div>
</x-ui.card>
