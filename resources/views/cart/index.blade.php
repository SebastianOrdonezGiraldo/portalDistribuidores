{{--
View contract:
- Source: App\Modules\Orders\Http\Controllers\CartController::index.
- Expects: $items, $total, $pricing and $unavailable from CartService.
- Owns: cart review UI and checkout navigation. Commercial decisions come from $pricing only.
- Live sync: PATCH cart.update expectsJson → CartLiveUpdatePresenter fragments (no client-side rule recalculation); behaviour in resources/js/cart/cart-page.js.
--}}
<x-app-layout>
    @php
        $itemsCount = $items->count();
        $unitsCount = (int) $items->sum(fn ($item) => (int) $item['qty']);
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

        $advisorUrl = ($currentAdvisor ?? null)?->whatsappUrl('Hola, tengo dudas con mi pedido en el portal ICMTHERAPY.')
            ?? ($supportWhatsappUrl ?? null);
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Mi carrito">
            <x-slot name="meta">
                <span data-cart-products-count>{{ number_format($itemsCount, 0, ',', '.') }} {{ $itemsCount === 1 ? 'producto' : 'productos' }}</span>
                ·
                <span data-cart-units-count>{{ number_format($unitsCount, 0, ',', '.') }} {{ $unitsCount === 1 ? 'unidad' : 'unidades' }}</span>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <x-cart.unavailable-notice :lines="$unavailable" class="mb-4" />

    @if($items->isEmpty())
        <x-ui.empty-state-panel
            eyebrow="Pedido en preparación"
            title="Tu carrito está listo para empezar"
            description="Explora el catálogo, agrega los productos que necesitas y arma tu pedido comercial en un solo lugar."
        >
            <x-slot name="icon">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-9 w-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                    <circle cx="9" cy="19" r="1.75" />
                    <circle cx="17" cy="19" r="1.75" />
                    <path d="M3 4h2l2.2 10.2a1 1 0 0 0 1 .8H18a1 1 0 0 0 .97-.76L20.6 8H7" />
                </svg>
            </x-slot>
            <x-slot name="action">
                <a href="{{ route('catalog.index') }}" class="btn btn-primary">Ir al catálogo</a>
            </x-slot>
        </x-ui.empty-state-panel>
    @else
        <div class="cart-page space-y-4" data-cart-live-root>
            <div class="cart-emptied">
                <p class="font-semibold text-slate-900">Tu carrito quedó vacío</p>
                <a href="{{ route('catalog.index') }}" class="btn btn-primary mt-4">Ir al catálogo</a>
            </div>

            <div data-commerce-status-root>
                <x-commerce.order-commercial-status :pricing="$pricing" :tier="$tier" context="cart" />
            </div>

            <div
                data-cart-sync-alert
                class="hidden rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950"
                role="alert"
                aria-live="polite"
            ></div>

            <form
                id="cart-update-form"
                action="{{ route('cart.update') }}"
                method="POST"
                novalidate
                data-loading-form
                data-cart-form
                data-cart-live="1"
                data-store-url="{{ route('cart.store') }}"
                data-checkout-allowed="{{ $checkoutAllowed ? '1' : '0' }}"
                class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_19rem] lg:items-start"
            >
                @csrf
                @method('PATCH')

                <x-ui.card padding="none" class="cart-list">
                    <div class="cart-list-head">
                        <span>Producto</span>
                        <span>Precio unitario</span>
                        <span>Cantidad</span>
                        <span class="text-right">Total</span>
                    </div>

                    <div data-cart-lines>
                        @foreach($items as $item)
                            @php
                                $product = $item['product'];
                                $lineKey = (string) $item['line_key'];
                                $qty = (int) $item['qty'];
                                $available = $item['available_qty'];
                                $stockLevel = $available !== null ? \App\Modules\Catalog\Support\StockLevel::fromQuantity($available) : null;
                            @endphp
                            <article
                                class="cart-line"
                                data-cart-item
                                data-line-key="{{ $lineKey }}"
                                data-product-id="{{ $product->id }}"
                                data-variant-id="{{ $item['variant']?->id }}"
                                data-product-name="{{ $product->name }}"
                                data-unit-label="{{ $item['unit_label'] }}"
                                data-qty="{{ $qty }}"
                                data-unit-price="{{ (float) $item['unit_price'] }}"
                                data-stock-limit="{{ $available ?? '' }}"
                            >
                                <div class="cart-line-product">
                                    <x-ui.product-thumb :product="$product" size="md" class="!h-12 !w-12 !p-1" />
                                    <div class="min-w-0">
                                        <a href="{{ route('products.show', $product) }}" class="cart-line-name">{{ $product->name }}</a>
                                        <p class="cart-line-meta">
                                            <span>SKU: {{ $product->sku }}</span>
                                            @if($item['variant_label'])
                                                <span>{{ $item['variant_label'] }}</span>
                                            @endif
                                            @if($stockLevel)
                                                <span class="cart-line-stock" data-level="{{ $stockLevel->key }}">
                                                    {{ $available > 0 ? number_format($available, 0, ',', '.').' '.($available === 1 ? 'disponible' : 'disponibles') : 'Sin stock' }}
                                                </span>
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <div class="cart-line-price" data-line-pricing>
                                    <x-cart.line-pricing
                                        :unit-price="$item['unit_price']"
                                        :silver-unit-price="$item['silver_unit_price']"
                                        :vat-label="$item['vat_label']"
                                        :gold-pricing-applied="$goldPricingApplied"
                                        :line-savings="$item['line_savings']"
                                        :is-gold="$isGold"
                                    />
                                </div>

                                <div class="cart-line-qty">
                                    <div class="cart-stepper">
                                        <button type="button" data-cart-step="-1" class="cart-step" @disabled($available === 0) aria-label="Disminuir cantidad de {{ $product->name }}">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14"/></svg>
                                        </button>
                                        <input
                                            type="number"
                                            inputmode="numeric"
                                            name="quantities[{{ $lineKey }}]"
                                            min="1"
                                            step="1"
                                            value="{{ $qty }}"
                                            @if($available !== null) max="{{ (int) $available }}" @endif
                                            class="cart-step-value no-number-spinner"
                                            data-cart-qty
                                            aria-label="Cantidad de {{ $product->name }}"
                                        >
                                        <button type="button" data-cart-step="1" class="cart-step" @disabled($available === 0) aria-label="Aumentar cantidad de {{ $product->name }}">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="cart-line-total" data-line-subtotal>
                                    <x-cart.line-subtotal :subtotal="$item['subtotal']" />
                                </div>

                                <button type="button" data-cart-remove class="cart-line-remove" aria-label="Quitar {{ $product->name }}" title="Quitar">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M9 7V5h6v2M6 7l1 12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-12"/></svg>
                                </button>

                                <p class="cart-line-note" data-line-note role="status" @if($available === null || $qty <= $available) hidden @endif>
                                    @if($available !== null && $qty > $available)
                                        {{ $available > 0
                                            ? 'Pediste '.$qty.' y ahora hay '.$available.'. Ajusta la cantidad para continuar.'
                                            : 'Se agotó. Quítalo para continuar con el pedido.' }}
                                    @endif
                                </p>
                            </article>
                        @endforeach
                    </div>

                    <div class="mt-2 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3">
                        <a href="{{ route('catalog.index') }}" class="focus-ring inline-flex min-h-10 items-center gap-1.5 rounded text-sm font-semibold text-brand-dark hover:underline">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
                            Seguir comprando
                        </a>
                        <button type="submit" form="cart-clear-form" class="focus-ring inline-flex min-h-10 items-center rounded px-1 text-sm font-medium text-slate-500 hover:text-red-700 hover:underline">
                            Vaciar carrito
                        </button>
                    </div>
                </x-ui.card>

                <aside class="min-w-0 max-w-full space-y-3 lg:sticky lg:top-24 lg:h-fit">
                    <x-ui.card padding="none" class="min-w-0 p-4">
                        <div data-order-summary-root>
                            <x-cart.order-summary
                                :products-subtotal="$productsSubtotal"
                                :gross-total="$grossTotal"
                                :gold-pricing-applied="$goldPricingApplied"
                                :gold-savings="$goldSavings"
                                :is-gold="$isGold"
                            />
                        </div>

                        <div class="cart-checkout-bar lg:mt-4">
                            <p class="cart-checkout-bar-total">
                                Total
                                <strong data-cart-bar-total>{{ $money($grossTotal) }}</strong>
                            </p>
                            <div data-checkout-cta-root>
                                <x-cart.checkout-cta :checkout-allowed="$checkoutAllowed" />
                            </div>
                        </div>
                        <button
                            type="submit"
                            formnovalidate
                            class="btn btn-secondary mt-3 w-full justify-center"
                            data-loading-label="Actualizando..."
                            data-cart-update
                            data-cart-manual-update
                        >
                            Actualizar cantidades
                        </button>
                        <input type="hidden" name="redirect_checkout" value="0" data-redirect-checkout-input>
                    </x-ui.card>

                    @if($advisorUrl)
                        <div class="cart-advisor">
                            <p>
                                ¿Dudas con tu pedido?
                                @if($currentAdvisor ?? null)
                                    <span class="block text-xs text-slate-500">Tu asesor: {{ $currentAdvisor->name }}</span>
                                @endif
                            </p>
                            <a href="{{ $advisorUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary shrink-0">Contactar asesor</a>
                        </div>
                    @endif
                </aside>
            </form>

            <form id="cart-clear-form" action="{{ route('cart.update') }}" method="POST" class="hidden" data-confirm="Se quitarán todos los productos del carrito. No se puede deshacer.">
                @csrf
                @method('PATCH')
                @foreach($items as $item)
                    <input type="hidden" name="quantities[{{ $item['line_key'] }}]" value="0">
                @endforeach
            </form>

            <div class="cart-undo" data-cart-undo role="status" hidden>
                <p class="min-w-0 truncate" data-cart-undo-text></p>
                <div class="flex shrink-0">
                    <button type="button" data-cart-undo-button>Deshacer</button>
                    <button type="button" data-cart-undo-close aria-label="Cerrar aviso">✕</button>
                </div>
            </div>
        </div>
    @endif
</x-app-layout>
