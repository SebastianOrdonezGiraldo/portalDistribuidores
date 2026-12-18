{{-- Single window shared by every stock-alert-button on the page (see stock-alerts.js). --}}
@php
    $viewer = auth()->user();
@endphp

@if($viewer?->isDistributor())
    @php
        $alerts = app(\App\Modules\StockAlerts\Services\StockAlertService::class);
        $offersWhatsapp = $alerts->canUseWhatsapp($viewer);
    @endphp

    <div
        id="stock-alert-modal"
        class="stock-alert-modal hidden"
        data-stock-alert-modal
        data-url="{{ route('stock-alerts.store', absolute: false) }}"
        role="dialog"
        aria-modal="true"
        aria-labelledby="stock-alert-modal-title"
    >
        <div class="stock-alert-panel">
            <button type="button" class="stock-alert-close focus-ring" data-stock-alert-close aria-label="Cerrar">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>

            <span class="stock-alert-badge" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a2 2 0 0 0 3.4 0"/></svg>
            </span>

            <h3 id="stock-alert-modal-title" class="pr-10 text-lg font-semibold tracking-tight text-slate-900 sm:mt-4 sm:text-xl" data-stock-alert-title></h3>
            <p class="mt-0.5 line-clamp-2 text-sm text-slate-600 sm:mt-1">
                <span data-stock-alert-intro></span>
                <strong class="font-semibold text-slate-900" data-stock-alert-product></strong>
            </p>

            <form data-stock-alert-form class="mt-3 space-y-3 sm:mt-5" novalidate>
                @if($offersWhatsapp)
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-1 sm:gap-2.5">
                    <div class="stock-alert-option">
                        <label class="stock-alert-option-row">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-slate-900">Correo</span>
                                <span class="hidden truncate text-sm text-slate-500 sm:block" title="{{ $viewer->email }}">{{ $viewer->email }}</span>
                            </span>
                            <input type="checkbox" name="channels[]" value="email" class="form-checkbox" checked>
                        </label>
                    </div>

                    <div class="stock-alert-option">
                        <label class="stock-alert-option-row">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 20.5 5 16.2A8.5 8.5 0 1 1 8.2 19z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.7-2.2-1.1-1 .9a5 5 0 0 1-2.4-2.4l.9-1-1.1-2.2z"/></svg>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-semibold text-slate-900">WhatsApp</span>
                                <span class="hidden truncate text-sm text-slate-500 sm:block">Te escribe {{ $viewer->distributor->commercialAdvisor->name }}</span>
                            </span>
                            <input type="checkbox" name="channels[]" value="whatsapp" class="form-checkbox" data-stock-alert-whatsapp>
                        </label>
                    </div>
                    </div>

                    {{-- Choosing WhatsApp with this text in view is the consent the server asks for. --}}
                    <div data-stock-alert-phone class="hidden">
                        <label class="sr-only" for="stock-alert-phone">Celular</label>
                        <div class="stock-alert-phone">
                            <span aria-hidden="true">+57</span>
                            <input id="stock-alert-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" maxlength="16" placeholder="300 123 4567" value="{{ $alerts->suggestedPhone($viewer) }}" aria-describedby="stock-alert-consent">
                        </div>
                        <p id="stock-alert-consent" class="mt-1.5 text-xs text-slate-500">Al activarlo aceptas recibir este aviso por WhatsApp.</p>
                        <input type="hidden" name="whatsapp_consent" value="1">
                    </div>
                @else
                    <input type="hidden" name="channels[]" value="email">
                    <p class="text-sm text-slate-700">Te escribiremos a <strong class="break-all">{{ $viewer->email }}</strong>.</p>
                @endif
            </form>

            <p class="mt-3 hidden text-sm font-medium text-red-700" role="alert" data-stock-alert-error></p>

            <button type="button" class="mt-5 w-full justify-center" data-stock-alert-submit></button>
            <p class="mt-2 text-center text-xs sm:mt-3 text-slate-500" data-stock-alert-note>Te avisamos una sola vez. No reserva unidades.</p>
        </div>
    </div>
@endif
