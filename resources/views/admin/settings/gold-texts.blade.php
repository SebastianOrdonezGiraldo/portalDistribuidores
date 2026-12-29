{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\TierTextsAdminController::edit.
- Expects: $tier (DistributorTier::Gold) and $lastChange (updated_at, user_name) or null.
- Owns: texts Gold customers read above the catalog (x-tier.metrics-grid) and in "Ver mis beneficios" (x-tier.upgrade-modal).
- Notes: the preview copies those two components; keep them alike.
--}}
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header
            title="Reglas comerciales"
            subtitle="Lo que leen los clientes Oro arriba del catálogo y al abrir “Ver mis beneficios”. No cambia precios."
        />
    </x-slot>

    @php
        $discount = $tier->kpis()['discount'] ?? [];
        $texts = [
            'label' => (string) old('price_label', $discount['value_template'] ?? ''),
            'note' => (string) old('price_note', $discount['hint'] ?? ''),
            'intro' => (string) old('benefits_intro', $tier->upgrade()['modal_body'] ?? ''),
            'benefits' => (string) old('benefits', implode("\n", $tier->benefits())),
        ];
    @endphp

    <x-admin.settings.tabs />

    <div class="commerce-settings" x-data="{{ Js::from($texts) }}">
        <x-ui.card class="p-5">
            <form action="{{ route('admin.settings.commerce.texts.update') }}" method="POST" data-loading-form class="space-y-4">
                @csrf
                @method('PATCH')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label" for="price_label">Texto destacado</label>
                        <x-ui.input id="price_label" name="price_label" :value="$texts['label']" x-model="label" maxlength="40" required />
                        <x-input-error :messages="$errors->get('price_label')" />
                    </div>
                    <div>
                        <label class="form-label" for="price_note">Frase debajo (opcional)</label>
                        <x-ui.input id="price_note" name="price_note" :value="$texts['note']" x-model="note" maxlength="80" />
                        <x-input-error :messages="$errors->get('price_note')" />
                    </div>
                </div>
                <div>
                    <label class="form-label" for="benefits_intro">Mensaje de la ventana de beneficios (opcional)</label>
                    <x-ui.textarea id="benefits_intro" name="benefits_intro" rows="3" x-model="intro" maxlength="300">{{ $texts['intro'] }}</x-ui.textarea>
                    <x-input-error :messages="$errors->get('benefits_intro')" />
                </div>
                <div>
                    <label class="form-label" for="benefits">Beneficios, uno por línea</label>
                    <x-ui.textarea id="benefits" name="benefits" rows="6" x-model="benefits" required>{{ $texts['benefits'] }}</x-ui.textarea>
                    <p class="form-help">Hasta 8.</p>
                    <x-input-error :messages="[...$errors->get('benefits_list'), ...collect($errors->get('benefits_list.*'))->flatten()->unique()]" />
                </div>

                <div class="flex flex-col gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-xs text-slate-500">
                        @if($lastChange)
                            Último cambio: {{ \Illuminate\Support\Carbon::parse($lastChange->updated_at)->format('d/m/Y H:i') }} · {{ $lastChange->user_name ?? 'Usuario eliminado' }}
                        @endif
                    </p>
                    <x-ui.button type="submit" variant="primary" class="justify-center" data-loading-label="Guardando…">Guardar textos</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <section class="space-y-3" aria-label="Vista previa">
            <h2 class="card-title">Así lo ve el cliente</h2>
            <div class="card max-w-xs p-4">
                <div class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-brand-primary/10 text-brand-dark">
                    <x-ui.icon name="percent" class="h-5 w-5" />
                </div>
                <p class="mt-3 text-xs font-semibold text-slate-500">{{ $discount['label'] ?? '' }}</p>
                <p class="mt-1 break-words text-2xl font-semibold text-slate-900" x-text="label">{{ $texts['label'] }}</p>
                <p class="mt-1 text-xs text-slate-500" x-text="note">{{ $texts['note'] }}</p>
            </div>
            <div class="card p-5">
                <x-tier.badge :tier="$tier" />
                <p class="mt-3 text-lg font-semibold text-slate-900">{{ $tier->upgrade()['modal_title'] ?? '' }}</p>
                <p class="mt-2 break-words text-sm leading-relaxed text-slate-600" x-text="intro">{{ $texts['intro'] }}</p>
                <ul class="mt-3 space-y-2">
                    <template x-for="(benefit, index) in benefits.split('\n').filter((line) => line.trim() !== '')" :key="index">
                        <li class="flex items-start gap-2 text-sm text-slate-700">
                            <x-ui.icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-brand-primary" />
                            <span class="min-w-0 break-words" x-text="benefit"></span>
                        </li>
                    </template>
                </ul>
            </div>
        </section>
    </div>
</x-app-layout>
