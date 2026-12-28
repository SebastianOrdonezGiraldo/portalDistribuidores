{{--
View contract:
- Source: App\Modules\Orders\Http\Controllers\CheckoutController::__invoke.
- Expects: $items, $total, $pricing, $unavailable, $shortLines, $delivery (CheckoutDelivery), $reservationMinutes, $distributor, $branches, and $departments.
- Owns: final order form, collapsed delivery data, quote/pay choice, and order summary; behaviour in resources/js/orders/checkout.js.
- Notes: empty-cart redirects and role permissions are enforced before rendering.
--}}
<x-app-layout>
    @php
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');

        $tier = $items->isNotEmpty() ? $items->first()['tier'] : \App\Modules\Shared\Enums\DistributorTier::Silver;
        $isGold = $tier === \App\Modules\Shared\Enums\DistributorTier::Gold;

        /** @var \App\Modules\Orders\Pricing\OrderPricingResult|null $pricing */
        $pricing = $pricing ?? null;
        $checkoutAllowed = $pricing?->checkoutAllowed() ?? true;
        $goldPricingApplied = $pricing?->goldPricingApplied ?? false;
        $goldSavings = $pricing !== null ? (float) $pricing->goldSavingsDecimal() : 0.0;
        $hasGoldSavings = $goldPricingApplied && $goldSavings > 0.5;
        $grossTotal = $pricing !== null ? (float) $pricing->effectiveTotalDecimal() : (float) $total;
        $productsSubtotal = $hasGoldSavings
            ? (float) $pricing->silverCandidateTotalDecimal()
            : $grossTotal;

        $values = $delivery->values;
        $registeredName = $distributor?->name;
        $registeredNit = $distributor?->nit;
        $canSubmit = $checkoutAllowed && $shortLines->isEmpty();
        $intent = old('checkout_intent') === 'pay' ? 'pay' : 'quote';
        $selectedMethod = old('payment_method');
        $submitLabels = ['quote' => 'Enviar cotización', 'pay' => 'Confirmar pedido'];

        $visibleItems = 4;
        $hiddenCount = max(0, $items->count() - $visibleItems);
    @endphp

    <x-slot name="header">
        <div class="checkout-header">
            <a href="{{ route('cart.index') }}" class="checkout-back focus-ring" aria-label="Volver al carrito">
                <x-ui.icon name="arrow-left" class="h-5 w-5" />
            </a>
            <h1 class="text-balance text-2xl font-semibold tracking-tight text-slate-900">Confirmar pedido</h1>
        </div>
    </x-slot>

    <x-cart.unavailable-notice :lines="$unavailable" class="mb-4" />

    @if($shortLines->isNotEmpty())
        <div class="cart-unavailable mb-4" role="alert">
            <div class="min-w-0">
                <p class="font-semibold">No hay suficientes unidades para enviar este pedido</p>
                <ul class="mt-1 space-y-0.5">
                    @foreach($shortLines as $line)
                        <li>
                            {{ $line['product']->name }}@if($line['variant_label']) ({{ $line['variant_label'] }})@endif:
                            {{ $line['available_qty'] > 0 ? 'pediste '.$line['qty'].' y ahora hay '.$line['available_qty'] : 'se agotó' }}
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <form action="{{ route('orders.store') }}" method="POST" data-loading-form data-checkout-form class="cart-page grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_21rem] lg:items-start">
        @csrf
        {{-- Identidad del carrito (no old()): todas las pestañas del mismo carrito comparten la clave y el carrito solo se convierte en un pedido. --}}
        <input type="hidden" name="idempotency_key" value="{{ $checkoutKey }}">
        <input type="hidden" name="cart_fingerprint" value="{{ $cartFingerprint }}">

        <div class="min-w-0 space-y-4">
            <x-ui.card padding="none" class="min-w-0 p-4 sm:p-5">
                <h2 class="text-base font-bold text-slate-900">Entrega y contacto</h2>

                @if($branches->isNotEmpty())
                    <div class="mt-3">
                        <label class="form-label" for="branch_select">Sucursal de entrega</label>
                        <x-ui.select id="branch_select" data-checkout-branch>
                            <option value="">Otra dirección</option>
                            @foreach($branches as $branch)
                                <option
                                    value="{{ $branch->id }}"
                                    data-address="{{ $branch->address }}"
                                    data-city="{{ $branch->city }}"
                                    data-department="{{ $delivery->branchDepartments[$branch->id] ?? '' }}"
                                    data-contact="{{ $delivery->receivers[$branch->id]['name'] }}"
                                    data-phone="{{ $delivery->receivers[$branch->id]['phone'] }}"
                                    @selected($delivery->selectedBranchId === $branch->id)
                                >{{ $branch->name }}{{ $branch->city ? ' · '.$branch->city : '' }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                @endif

                {{-- Collapsed only when every field is already valid. --}}
                <details class="checkout-delivery" data-checkout-delivery @if(! $delivery->complete) open @endif>
                    <summary class="checkout-delivery-summary focus-ring">
                        <span class="min-w-0">
                            <span class="block font-semibold text-slate-900">
                                <span data-delivery-text="company_name">{{ $values['company_name'] }}</span>
                                <span class="font-normal text-slate-500">· NIT <span data-delivery-text="company_nit">{{ $values['company_nit'] }}</span></span>
                            </span>
                            <span class="block">
                                <span data-delivery-text="company_address">{{ $values['company_address'] }}</span>,
                                <span data-delivery-text="city">{{ $values['city'] }}</span>,
                                <span data-delivery-text="department">{{ $values['department'] }}</span>
                            </span>
                            <span class="block text-slate-500">
                                <span data-delivery-text="contact_name">{{ $values['contact_name'] }}</span> ·
                                <span data-delivery-text="phone">{{ $values['phone'] }}</span>
                                <span class="block break-all" data-delivery-text="contact_email">{{ $values['contact_email'] }}</span>
                            </span>
                        </span>
                        <span class="shrink-0 font-semibold text-brand-dark underline-offset-2 hover:underline">Cambiar</span>
                    </summary>

                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="form-label" for="company_address">Dirección *</label>
                            <x-ui.input id="company_address" name="company_address" :value="$values['company_address']" maxlength="180" required />
                            <x-input-error :messages="$errors->get('company_address')" />
                        </div>
                        <div>
                            <label class="form-label" for="city">Ciudad *</label>
                            <x-ui.input id="city" name="city" :value="$values['city']" maxlength="120" required />
                            <x-input-error :messages="$errors->get('city')" />
                        </div>
                        <div>
                            <label class="form-label" for="department">Departamento *</label>
                            <x-ui.select id="department" name="department" required>
                                <option value="">Selecciona un departamento</option>
                                @foreach($departments as $department)
                                    <option value="{{ $department }}" @selected($values['department'] === $department)>{{ $department }}</option>
                                @endforeach
                            </x-ui.select>
                            <x-input-error :messages="$errors->get('department')" />
                        </div>
                        <div>
                            <label class="form-label" for="phone">Teléfono *</label>
                            <x-ui.input id="phone" type="tel" name="phone" :value="$values['phone']" maxlength="40" placeholder="300 000 0000" required />
                            <x-input-error :messages="$errors->get('phone')" />
                        </div>
                        <div>
                            <label class="form-label" for="contact_name">Nombre de contacto *</label>
                            <x-ui.input id="contact_name" name="contact_name" :value="$values['contact_name']" maxlength="120" required />
                            <x-input-error :messages="$errors->get('contact_name')" />
                        </div>
                        <div>
                            <label class="form-label" for="contact_email">Correo de contacto *</label>
                            <x-ui.input id="contact_email" type="email" name="contact_email" :value="$values['contact_email']" maxlength="120" required />
                            <x-input-error :messages="$errors->get('contact_email')" />
                        </div>
                        {{-- Registered legal name and NIT only change with an admin's permission. --}}
                        @if(blank($registeredName))
                        <div>
                            <label class="form-label" for="company_name">Razón social *</label>
                            <x-ui.input id="company_name" name="company_name" :value="$values['company_name']" maxlength="120" required />
                            <x-input-error :messages="$errors->get('company_name')" />
                        </div>
                        @endif
                        @if(blank($registeredNit))
                        <div>
                            <label class="form-label" for="company_nit">NIT / Cédula *</label>
                            <x-ui.input
                                id="company_nit"
                                name="company_nit"
                                :value="$values['company_nit']"
                                inputmode="numeric"
                                pattern="[0-9]+"
                                title="Solo números, sin puntos, espacios ni guiones"
                                maxlength="40"
                                placeholder="9001234567"
                                required
                            />
                            <p class="form-help">Solo números, sin puntos ni guiones.</p>
                            <x-input-error :messages="$errors->get('company_nit')" />
                        </div>
                        @endif
                        @if($distributor && auth()->user()?->can('manageBranches'))
                            <fieldset
                                class="rounded-xl border border-slate-200 bg-slate-50 p-3 sm:col-span-2"
                                data-checkout-save-address
                                data-company-address="{{ $distributor->address }}"
                                data-company-city="{{ $distributor->city }}"
                                @unless(old('save_address')) hidden disabled @endunless
                            >
                                <x-ui.checkbox name="save_address" value="1" :checked="(bool) old('save_address')" label="Guardar esta dirección para próximos pedidos" />
                                <div class="mt-3" data-save-address-name @unless(old('save_address')) hidden @endunless>
                                    <label class="form-label" for="address_name">Nombre de la sucursal *</label>
                                    <x-ui.input id="address_name" name="address_name" :value="old('address_name')" maxlength="120" placeholder="Ej: Bodega norte" />
                                    <x-input-error :messages="$errors->get('address_name')" />
                                </div>
                            </fieldset>
                        @endif
                        @if(filled($registeredName) && filled($registeredNit))
                            <p class="text-sm text-slate-600 sm:col-span-2">
                                A nombre de <strong class="text-slate-900">{{ $registeredName }}</strong>, NIT {{ $registeredNit }}. ¿Cambiaron estos datos?
                                <a href="{{ route('empresa.profile.edit') }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">Pídele el cambio al administrador</a>.
                            </p>
                        @endif
                    </div>
                </details>

                <div class="mt-4">
                    <label class="form-label" for="notes">Observaciones para el despacho (opcional)</label>
                    <x-ui.textarea id="notes" name="notes" rows="2" maxlength="300" placeholder="Referencias de entrega, horarios o quién recibe">{{ old('notes') }}</x-ui.textarea>
                    <x-input-error :messages="$errors->get('notes')" />
                </div>
            </x-ui.card>

            @if($canSubmit)
                <x-ui.card padding="none" class="min-w-0 p-4 sm:p-5">
                    <fieldset>
                        <legend class="text-base font-bold text-slate-900">¿Cómo quieres continuar?</legend>
                        <div class="mt-3 grid gap-2 sm:grid-cols-2">
                            <label class="checkout-choice">
                                <input type="radio" name="checkout_intent" value="quote" data-submit-label="{{ $submitLabels['quote'] }}" @checked($intent === 'quote')>
                                <span>
                                    <span class="block font-semibold text-slate-900">Pedir cotización</span>
                                    <span class="block text-xs text-slate-600">Recibes el PDF por correo, vigente por 1 día. No pagas ahora.</span>
                                </span>
                            </label>
                            <label class="checkout-choice">
                                <input type="radio" name="checkout_intent" value="pay" data-submit-label="{{ $submitLabels['pay'] }}" @checked($intent === 'pay')>
                                <span>
                                    <span class="block font-semibold text-slate-900">Pagar por transferencia</span>
                                    <span class="block text-xs text-slate-600">Tienes {{ $reservationMinutes }} minutos para transferir y subir el comprobante.</span>
                                </span>
                            </label>
                        </div>
                        <x-input-error class="mt-2" :messages="$errors->get('checkout_intent')" />
                    </fieldset>

                    <fieldset class="mt-4 border-t border-slate-200 pt-4" data-checkout-payment @if($intent !== 'pay') hidden disabled @endif>
                        <legend class="sr-only">Método de pago</legend>
                        <p class="text-sm font-semibold text-slate-900" aria-hidden="true">Método de pago</p>
                        <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach(\App\Modules\Shared\Enums\PaymentMethod::cases() as $method)
                                <label class="checkout-choice checkout-choice--compact">
                                    <input type="radio" name="payment_method" value="{{ $method->value }}" required @checked($selectedMethod === $method->value)>
                                    <span class="font-semibold text-slate-900">{{ $method->label() }}</span>
                                </label>
                            @endforeach
                        </div>
                        <x-input-error class="mt-2" :messages="$errors->get('payment_method')" />

                        @foreach(\App\Modules\Shared\Enums\PaymentMethod::cases() as $method)
                            <ul class="mt-3 space-y-0.5 rounded-xl bg-slate-50 px-3 py-2.5 text-sm text-slate-700" data-payment-details="{{ $method->value }}" @if($selectedMethod !== $method->value) hidden @endif>
                                @foreach($method->instructionLines() as $line)
                                    <li>{{ $line }}</li>
                                @endforeach
                            </ul>
                        @endforeach
                        <p class="form-help">Al confirmar verás estos datos de nuevo y podrás subir el comprobante. Transfiere después de confirmar.</p>
                    </fieldset>
                </x-ui.card>
            @endif
        </div>

        <aside class="min-w-0 max-w-full space-y-3 lg:sticky lg:top-24 lg:h-fit">
            <x-ui.card padding="none" class="min-w-0 p-4">
                <x-cart.order-summary
                    :products-subtotal="$productsSubtotal"
                    :gross-total="$grossTotal"
                    :gold-pricing-applied="$goldPricingApplied"
                    :gold-savings="$goldSavings"
                    :is-gold="$isGold"
                />

                <div class="mt-3 empty:hidden">
                    <x-commerce.order-commercial-status :pricing="$pricing" :tier="$tier" context="checkout" />
                </div>

                <div class="cart-checkout-bar lg:mt-4">
                    <p class="cart-checkout-bar-total">
                        Total
                        <strong>{{ $money($grossTotal) }}</strong>
                    </p>
                    <div class="min-w-0 flex-1">
                        @if($canSubmit)
                            <button type="submit" class="btn btn-primary w-full justify-center" data-loading-label="Enviando..." data-checkout-confirm>{{ $submitLabels[$intent] }}</button>
                        @else
                            <a href="{{ route('cart.index') }}" class="btn btn-primary w-full justify-center">{{ $shortLines->isNotEmpty() ? 'Ajustar en el carrito' : 'Volver al carrito' }}</a>
                        @endif
                    </div>
                </div>

                <div class="mt-4 flex items-center justify-between gap-3 border-t border-slate-200 pt-3">
                    <h3 class="text-sm font-semibold text-slate-900">{{ $items->count() }} {{ $items->count() === 1 ? 'producto' : 'productos' }}</h3>
                    <a href="{{ route('cart.index') }}" class="focus-ring rounded text-sm font-semibold text-brand-dark hover:underline">Modificar</a>
                </div>
                <ul class="divide-y divide-slate-100">
                    @foreach($items as $item)
                        @php $product = $item['product']; @endphp
                        <li class="checkout-line" @if($loop->index >= $visibleItems) hidden data-checkout-extra-line @endif>
                            <x-ui.product-thumb :product="$product" size="sm" class="!h-10 !w-10 !p-0.5" />
                            <div class="min-w-0 flex-1">
                                <p class="line-clamp-2 text-sm font-medium leading-snug text-slate-900">{{ $product->name }}</p>
                                <p class="text-xs text-slate-500">{{ $product->sku }}@if($item['variant_label']) · {{ $item['variant_label'] }}@endif · {{ \App\Modules\Orders\Support\UnitLabel::format((int) $item['qty'], $item['unit_label']) }}</p>
                            </div>
                            <p class="shrink-0 text-sm font-semibold tabular-nums text-slate-900">{{ $money($item['subtotal']) }}</p>
                        </li>
                    @endforeach
                </ul>
                @if($hiddenCount > 0)
                    <button type="button" class="focus-ring mt-1 min-h-10 w-full rounded text-sm font-semibold text-brand-dark hover:underline" data-checkout-show-all>
                        Ver los {{ $items->count() }} productos
                    </button>
                @endif
            </x-ui.card>

            <x-cart.advisor-contact :advisor="$currentAdvisor ?? null" :fallback-url="$supportWhatsappUrl ?? null" />
        </aside>
    </form>
</x-app-layout>
