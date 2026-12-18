{{-- Single window shared by every stock-alert-button on the page (see stock-alerts.js). --}}
@php
    $viewer = auth()->user();
@endphp

@if($viewer?->isDistributor())
    @php
        $alerts = app(\App\Modules\StockAlerts\Services\StockAlertService::class);
        $offersWhatsapp = $alerts->canUseWhatsapp($viewer);
    @endphp

    <x-ui.modal id="stock-alert-modal" data-stock-alert-modal data-url="{{ route('stock-alerts.store', absolute: false) }}" title="Avísame cuando haya">
        <p class="text-sm text-slate-600" data-stock-alert-product></p>

        <form data-stock-alert-form class="mt-4 space-y-3" novalidate>
            @if($offersWhatsapp)
                <x-ui.checkbox name="channels[]" value="email" :checked="true" label="Por correo" :help="$viewer->email" />
                <x-ui.checkbox name="channels[]" value="whatsapp" label="Por WhatsApp" help="Te escribe tu asesor comercial." data-stock-alert-whatsapp />

                <div data-stock-alert-phone class="hidden space-y-3 rounded-xl border border-slate-200 p-3">
                    <div>
                        <label class="form-label" for="stock-alert-phone">Celular</label>
                        <x-ui.input id="stock-alert-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="20" placeholder="300 123 4567" :value="$alerts->suggestedPhone($viewer)" />
                    </div>
                    <x-ui.checkbox name="whatsapp_consent" value="1" label="Acepto recibir este aviso por WhatsApp en este número." />
                </div>
            @else
                <input type="hidden" name="channels[]" value="email">
                <p class="text-sm text-slate-700">Te escribiremos a <strong class="break-all">{{ $viewer->email }}</strong>.</p>
            @endif

            <p class="text-xs text-slate-500">Es un solo aviso. Las unidades no quedan reservadas.</p>
        </form>

        <p class="mt-4 hidden text-sm text-slate-700" data-stock-alert-active>Ya tienes activo el aviso de este producto.</p>

        <p class="mt-3 hidden text-sm font-medium text-red-700" role="alert" data-stock-alert-error></p>

        <div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button type="button" class="btn btn-secondary justify-center" data-stock-alert-close>Cerrar</button>
            <button type="button" class="btn btn-primary justify-center" data-stock-alert-submit>Avísame</button>
        </div>
    </x-ui.modal>
@endif
