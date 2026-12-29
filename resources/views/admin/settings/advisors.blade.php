{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\CommercialAdvisorAdminController::index.
- Expects: $advisors (CommercialAdvisor with active_distributors_count) and $withoutAdvisor (active companies without one).
- Owns: commercial advisors. Each form has its own error bag (see SaveCommercialAdvisorRequest) and opens again if it was rejected.
--}}
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header
            title="Reglas comerciales"
            subtitle="El asesor recibe los pedidos de sus empresas y aparece como su contacto en el portal."
        />
    </x-slot>

    <x-admin.settings.tabs />

    @if($withoutAdvisor > 0)
        <p class="mb-4 max-w-4xl rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            {{ $withoutAdvisor === 1 ? '1 empresa activa no tiene asesor.' : number_format($withoutAdvisor, 0, ',', '.').' empresas activas no tienen asesor.' }}
            <a href="{{ route('admin.distributors.index', ['status' => 'active', 'advisor' => 'none']) }}" class="font-semibold underline">Asignar</a>
        </p>
    @endif

    <x-ui.card padding="none" class="max-w-4xl divide-y divide-slate-200" x-data="{ open: {{ Js::from(collect(['new', ...$advisors->modelKeys()])->first(fn ($key) => $errors->getBag('advisor_'.$key)->any())) }} }">
        @foreach([...$advisors, null] as $advisor)
            @php
                $key = $advisor->id ?? 'new';
                $bag = $errors->getBag('advisor_'.$key);
                $value = fn (string $field) => $bag->any() ? old($field) : ($advisor?->{$field} ?? '');
                $clients = (int) ($advisor->active_distributors_count ?? 0);
            @endphp

            <div class="p-4 sm:px-5" data-advisor="{{ $key }}">
                <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                    @if($advisor)
                        <div class="min-w-0">
                            <h2 class="flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-900">
                                {{ $advisor->name }}
                                @unless($advisor->is_active)
                                    <x-ui.badge>Inactivo</x-ui.badge>
                                @endunless
                            </h2>
                            <p class="mt-0.5 break-words text-sm text-slate-600">{{ $advisor->email }} · <span class="whitespace-nowrap">{{ $advisor->whatsappDisplay() }}</span></p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                <a href="{{ route('admin.distributors.index', ['advisor' => $advisor->id]) }}" class="font-medium text-brand-dark underline">{{ $clients === 1 ? '1 empresa activa' : number_format($clients, 0, ',', '.').' empresas activas' }}</a>
                                · {{ filled($advisor->whatsapp_phone_number_id) ? 'Avisos por WhatsApp y correo' : 'Avisos solo por correo' }}
                            </p>
                        </div>
                    @endif
                    <button
                        type="button"
                        class="btn btn-secondary !px-3 !py-1.5 text-xs"
                        x-show="open !== {{ Js::from($key) }}"
                        @click="open = {{ Js::from($key) }}; $nextTick(() => $root.querySelector('#advisor-{{ $key }}-name').focus())"
                    >{{ $advisor ? 'Editar' : 'Nuevo asesor' }}@if($advisor)<span class="sr-only"> a {{ $advisor->name }}</span>@endif</button>
                </div>

                <div x-show="open === {{ Js::from($key) }}" x-cloak class="{{ $advisor ? 'mt-4' : '' }}">
                    @unless($advisor)
                        <h2 class="mb-3 text-sm font-semibold text-slate-900">Nuevo asesor</h2>
                    @endunless
                    <form id="advisor-form-{{ $key }}"
                          action="{{ $advisor ? route('admin.settings.commerce.advisors.update', $advisor) : route('admin.settings.commerce.advisors.store') }}"
                          method="POST"
                          data-loading-form
                          class="grid gap-3 sm:grid-cols-2">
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
                        <div>
                            <label class="form-label" for="advisor-{{ $key }}-meta">Identificador del número en Meta (opcional)</label>
                            <x-ui.input id="advisor-{{ $key }}-meta" name="whatsapp_phone_number_id" inputmode="numeric" :value="$value('whatsapp_phone_number_id')" maxlength="40" />
                            <p class="form-help">Para enviar avisos por WhatsApp desde este número. Vacío: solo correo.</p>
                            <x-input-error :messages="$bag->get('whatsapp_phone_number_id')" />
                        </div>
                    </form>

                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <button type="submit" form="advisor-form-{{ $key }}" class="btn btn-primary" data-loading-label="Guardando…">{{ $advisor ? 'Guardar' : 'Crear asesor' }}</button>
                        <button type="button" class="btn btn-secondary" @click="open = null">Cancelar</button>

                        @if($advisor && $advisor->is_active && $clients > 0)
                            <p class="text-xs text-slate-500 sm:ml-auto">Para desactivarlo, primero pasa sus empresas a otro asesor.</p>
                        @elseif($advisor)
                            <form action="{{ route('admin.settings.commerce.advisors.active', $advisor) }}" method="POST" class="sm:ml-auto"
                                  @if($advisor->is_active) data-confirm-danger data-confirm="{{ $advisor->name }} ya no se podrá asignar a empresas. Puedes activarlo de nuevo cuando quieras." @endif>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $advisor->is_active ? 0 : 1 }}">
                                <button type="submit" class="btn btn-secondary">{{ $advisor->is_active ? 'Desactivar' : 'Activar' }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </x-ui.card>
</x-app-layout>
