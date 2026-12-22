@push('head')
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta name="robots" content="index,follow">
@endpush

{{--
View contract:
- Source: App\Modules\Catalog\Http\Controllers\ProductController::show.
- Expects: $product plus view data from ProductController::buildViewData(), breadcrumbs, document variables,
  related/alternative paginators, and optional tier pricing fields ($showTierPricing, $distributorTier, $pricingMode,
  dual-price strings, $variantPriceMap).
- Owns: product presentation, add-to-cart form, media gallery, document links, and related product sections.
- Notes: protected document authorization/downloads stay in Documents module; cart writes stay in CartController.
--}}
<x-app-layout>
    {{-- Presentation state for media URLs and defaults; commercial availability is prepared before rendering. --}}
    @php
        $defaultQty = $stepValue;
        $defaultStockLimit = is_numeric($stock ?? null) ? max(0, (int) floor((float) $stock)) : null;
        $mainPhotoUrl = $mainPhoto ? \App\Modules\Shared\Support\PublicMediaUrl::fromPublicDisk($mainPhoto->path) : null;
        $mainPhotoDimensions = $mainPhoto?->resolvedDimensions() ?? ['width' => 1200, 'height' => 1200];
        $mainPhotoSrcset = $mainPhoto?->responsiveSrcsetFromKnownVariants();
        $mainPhotoSizes = '(min-width: 1024px) 50vw, 100vw';
        $thumbSizes = '64px';
        $showTierPricing = (bool) ($showTierPricing ?? false);
        $showDualPricing = (bool) ($showDualPricing ?? false);
        $isLockedDiscount = (bool) ($isLockedDiscount ?? false);
        $distributorTier = $distributorTier ?? null;
        $pricingMode = $pricingMode ?? 'single';
        $variantPriceMap = $variantPriceMap ?? [];
        $savingsTemplate = $savingsTemplate ?? 'Ahorras :amount';
        $savingsText = $savingsText ?? '';
        $formattedGold = $formattedGold ?? $formattedPrice;
        $formattedSilver = $formattedSilver ?? $formattedPrice;
        $priceBadge = $priceBadge ?? 'Precio Oro';
        $standardLabel = $standardLabel ?? 'Precio estándar';
        $tierPriceLabel = $tierPriceLabel ?? 'Precio Oro';
        $displaySavings = (float) ($displaySavings ?? 0);
        $canViewPrices = (bool) ($canViewPrices ?? false);
    @endphp

    {{-- Mismo chrome de header que el catálogo (catalogToolbar), no el buscador global. --}}
    <x-slot name="catalogToolbar">
        <form method="GET" action="{{ route('catalog.index') }}" class="catalog-toolbar catalog-toolbar--search-only">
            <div class="catalog-toolbar-controls">
                <div class="catalog-search-field">
                    <label class="sr-only" for="product-top-search">Buscar productos</label>
                    <svg xmlns="http://www.w3.org/2000/svg" class="catalog-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8" />
                        <path d="m21 21-4.35-4.35" />
                    </svg>
                    <input
                        id="product-top-search"
                        type="text"
                        name="term"
                        value=""
                        placeholder="Buscar producto, SKU, marca o categoría"
                        class="catalog-search-input"
                    >
                </div>
            </div>
        </form>
    </x-slot>

    <div class="product-detail-page space-y-4 pb-24 lg:pb-8">
        <nav aria-label="Breadcrumb" class="product-breadcrumb">
            <ol class="flex min-w-0 items-center gap-1.5">
                <li>
                    <a href="{{ auth()->check() ? route('dashboard') : route('catalog.index') }}" class="focus-ring">Inicio</a>
                </li>
                <li aria-hidden="true">/</li>
                <li>
                    <a href="{{ route('catalog.index') }}" class="focus-ring">Catálogo</a>
                </li>
                @if($product->category_id)
                    <li aria-hidden="true">/</li>
                    <li>
                        <a
                            href="{{ route('catalog.index', ['category_id' => $product->category_id]) }}"
                            class="focus-ring"
                        >{{ $categoryName }}</a>
                    </li>
                @endif
                <li aria-hidden="true">/</li>
                <li aria-current="page" class="min-w-0 truncate text-slate-700">{{ $product->name }}</li>
            </ol>
        </nav>

        {{-- ──────────────────────────────────────────────────────────────
             HERO: imagen (izquierda) + info + compra (derecha)
        ────────────────────────────────────────────────────────────────── --}}
        <section class="product-detail-hero overflow-hidden rounded-xl border border-slate-200 bg-white shadow-soft lg:grid lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">

            {{-- Imagen principal con miniaturas integradas abajo --}}
            <div class="relative flex flex-col overflow-hidden border-b border-slate-200 bg-white lg:border-b-0 lg:border-r">
                <div class="group/img relative flex h-52 items-center justify-center p-4 sm:h-72 lg:h-auto lg:min-h-[22rem] lg:flex-1 lg:p-8">
                    @if($mainPhoto)
                        <img
                            data-product-main-image
                            src="{{ $mainPhotoUrl }}"
                            alt="{{ $product->name }}"
                            width="{{ $mainPhotoDimensions['width'] }}"
                            height="{{ $mainPhotoDimensions['height'] }}"
                            loading="eager"
                            fetchpriority="high"
                            decoding="sync"
                            @if($mainPhotoSrcset)
                                srcset="{{ $mainPhotoSrcset }}"
                                sizes="{{ $mainPhotoSizes }}"
                            @endif
                            data-image-fallback
                            class="h-full w-full object-contain object-center lg:max-h-[24rem]"
                        >
                        <div class="hidden text-center text-sm text-slate-500" data-main-image-placeholder>
                            <svg xmlns="http://www.w3.org/2000/svg" class="mx-auto mb-2 h-10 w-10 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m8 13 2.5-2.5 2.5 2.5 3-3 2 2"/><circle cx="9" cy="9" r="1.2"/></svg>
                            Imagen no disponible
                        </div>
                    @else
                        <div class="flex flex-col items-center justify-center gap-3 text-center">
                            <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-soft">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-14 w-14 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4">
                                    <rect x="3" y="5" width="18" height="14" rx="2"/>
                                    <path d="m8 13 2.5-2.5 2.5 2.5 3-3 2 2"/>
                                    <circle cx="9" cy="9" r="1.2"/>
                                </svg>
                            </div>
                            <p class="text-xs font-medium text-slate-400">Sin imagen disponible</p>
                        </div>
                    @endif
                </div>

                @if($galleryPhotos->count() > 1)
                    <div class="relative px-4 pb-4" data-product-gallery>
                        <div class="flex gap-2 overflow-x-auto py-1" style="scrollbar-width: thin;">
                            @foreach($galleryPhotos as $photo)
                                @php
                                    $thumbUrl = \App\Modules\Shared\Support\PublicMediaUrl::fromPublicDisk($photo->path);
                                    $thumbDimensions = $photo->resolvedDimensions();
                                    $thumbSrcset = $photo->responsiveSrcsetFromKnownVariants();
                                @endphp
                                <button
                                    type="button"
                                    data-product-thumb
                                    data-src="{{ $thumbUrl }}"
                                    data-alt="{{ $product->name }}"
                                    data-width="{{ $thumbDimensions['width'] }}"
                                    data-height="{{ $thumbDimensions['height'] }}"
                                    @if($thumbSrcset)
                                        data-srcset="{{ $thumbSrcset }}"
                                        data-sizes="{{ $mainPhotoSizes }}"
                                    @endif
                                    class="group/thumb h-14 w-14 shrink-0 overflow-hidden rounded-xl border-2 bg-white/90 transition focus-ring sm:h-16 sm:w-16 {{ $loop->first ? 'border-brand-primary shadow-sm' : 'border-white/70 hover:border-slate-300 hover:bg-white' }}"
                                    aria-label="Ver imagen {{ $loop->iteration }}"
                                >
                                    <img
                                        src="{{ $thumbUrl }}"
                                        alt="{{ $product->name }}"
                                        width="{{ $thumbDimensions['width'] }}"
                                        height="{{ $thumbDimensions['height'] }}"
                                        loading="{{ $loop->first ? 'eager' : 'lazy' }}"
                                        decoding="async"
                                        @if($thumbSrcset)
                                            srcset="{{ $thumbSrcset }}"
                                            sizes="{{ $thumbSizes }}"
                                        @endif
                                        class="h-full w-full object-contain p-1 transition duration-200 group-hover/thumb:scale-105"
                                    >
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- Información y compra --}}
            <div class="flex flex-col gap-4 p-4 sm:p-6 lg:p-7">

                {{-- Bloque: información del producto --}}
                <div>

                    {{-- Badges de estado --}}
                    <div class="mb-2 flex flex-wrap items-center gap-2 empty:hidden">
                        @if($product->isCurrentlyNew())
                            <span class="inline-flex items-center rounded-full bg-brand-primary px-2.5 py-1 text-xs font-bold text-white shadow-sm sm:text-xs" data-product-new-badge>
                                NUEVO
                            </span>
                        @endif

                        {{-- Solo Oro muestra badge de precio activo; en Plata confundiría con el precio a pagar. --}}
                        @if($showDualPricing && ! $isLockedDiscount)
                            <span class="inline-flex items-center rounded-full border border-amber-300/80 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-950">
                                {{ $priceBadge }}
                            </span>
                        @endif

                        @if($discountPercent)
                            <x-ui.badge variant="brand" class="!normal-case !tracking-normal">
                                −{{ $formatQty($discountPercent) }}% dto.
                            </x-ui.badge>
                        @endif
                    </div>

                    {{-- Nombre del producto --}}
                    <h1 class="text-balance text-lg font-bold leading-snug text-slate-950 sm:text-2xl">
                        {{ $product->name }}
                    </h1>

                    {{-- Marca + SKU --}}
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
                        @if(filled($product->brand))
                            <p>Marca <span class="font-semibold text-slate-900">{{ $brand }}</span></p>
                        @endif
                        <div class="flex items-center gap-1.5">
                            <p>SKU <span class="font-semibold text-slate-900">{{ $product->sku }}</span></p>
                            <button
                                type="button"
                                data-copy-sku
                                data-value="{{ $product->sku }}"
                                title="Copiar SKU"
                                class="inline-flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-400 transition hover:border-slate-300 hover:text-slate-600 focus-ring"
                                aria-label="Copiar SKU"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="9" y="9" width="13" height="13" rx="2"/>
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                </div>

                {{-- Bloque: precio y acción de compra --}}
                <div class="border-t border-slate-100 pt-4">

                    {{-- Promo --}}
                    @if($promoLabel)
                        <div class="mb-4 flex items-center gap-2 rounded-lg border border-brand-primary/20 bg-brand-primary/5 px-3 py-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 text-brand-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                            </svg>
                            <p class="text-sm font-semibold text-brand-dark">{{ $promoLabel }}</p>
                        </div>
                    @endif

                    {{-- Precio: solo con sesión; los visitantes reciben la invitación a ingresar --}}
                    @if(! $canViewPrices)
                        <x-catalog.login-for-prices class="mb-5" />
                        @if(! $canBuy && $product->is_active)
                            <x-catalog.stock-alert-button :product="$product" class="mb-5 !min-h-11" />
                        @endif
                    @else
                    <div class="mb-3">
                        @if($showDualPricing)
                            @if($isLockedDiscount)
                                {{-- Plata: tu precio es el héroe; Oro es una pista discreta --}}
                                <div class="product-detail-price">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <p class="text-xs font-semibold text-slate-400">Tu precio</p>
                                        @if($distributorTier)
                                            <x-tier.badge :tier="$distributorTier" size="sm" :interactive="$distributorTier->hasBenefitsModal()" />
                                        @endif
                                    </div>

                                    <div class="mt-1.5 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                        <span
                                            class="product-detail-price__hero tabular-nums text-slate-950"
                                            data-variant-price-target
                                            data-variant-silver-target
                                            data-default-value="{{ $formattedSilver }}"
                                        >{{ $formattedSilver }}</span>
                                        <span class="text-sm text-slate-500">/ {{ $unitLabelLower }} · {{ $vatLabel }}</span>
                                    </div>

                                    @if($displaySavings > 0)
                                        <button
                                            type="button"
                                            class="product-detail-price__nudge mt-3"
                                            @click="$dispatch('open-modal', 'tier-upgrade')"
                                        >
                                            <span class="product-detail-price__nudge-label">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 shrink-0 text-amber-700" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                    <path d="M12 2.5 14.6 8l6 .5-4.6 4 1.4 5.8L12 15.8 6.6 18.3 8 12.5 3.4 8.5l6-.5L12 2.5Z"/>
                                                </svg>
                                                Con Oro
                                            </span>
                                            <span
                                                class="tabular-nums font-semibold text-amber-950"
                                                data-variant-gold-target
                                                data-default-value="{{ $formattedGold }}"
                                            >{{ $formattedGold }}</span>
                                            <span class="text-amber-800/80">·</span>
                                            <span
                                                class="font-medium text-amber-900/90"
                                                data-variant-savings-target
                                                data-default-value="{{ $savingsText }}"
                                                data-savings-template="{{ $savingsTemplate }}"
                                            >{{ $savingsText }}</span>
                                        </button>
                                    @endif
                                </div>
                            @else
                                {{-- Oro: precio activo grande; estándar tachado y ahorro compacto --}}
                                <div class="product-detail-price">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <p class="text-xs font-semibold text-amber-800/70">{{ $tierPriceLabel }}</p>
                                        @if($distributorTier)
                                            <x-tier.badge :tier="$distributorTier" size="sm" :interactive="$distributorTier->hasBenefitsModal()" />
                                        @endif
                                    </div>

                                    <div class="mt-1.5">
                                        <div class="flex flex-wrap items-baseline gap-x-2.5 gap-y-1">
                                            <span
                                                class="product-detail-price__hero product-detail-price__hero--gold tabular-nums"
                                                data-variant-gold-target
                                                data-default-value="{{ $formattedGold }}"
                                            >{{ $formattedGold }}</span>
                                            <span
                                                class="text-base tabular-nums text-slate-400 line-through"
                                                data-variant-silver-target
                                                data-default-value="{{ $formattedSilver }}"
                                            >{{ $formattedSilver }}</span>
                                        </div>
                                        <p class="mt-1 text-sm text-slate-500">/ {{ $unitLabelLower }} · {{ $vatLabel }}</p>
                                        @if($displaySavings > 0)
                                            <p class="product-detail-price__save mt-2">
                                                <span
                                                    data-variant-savings-target
                                                    data-default-value="{{ $savingsText }}"
                                                    data-savings-template="{{ $savingsTemplate }}"
                                                >{{ $savingsText }}</span>
                                            </p>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        @else
                            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                <span class="sr-only">Precio</span>
                                <span
                                    class="product-detail-price__hero tabular-nums text-slate-950"
                                    data-variant-price-target
                                    data-default-value="{{ $formattedPrice }}"
                                >{{ $formattedPrice }}</span>
                                <span class="text-sm text-slate-500">/ {{ $unitLabelLower }} · {{ $vatLabel }}</span>
                            </div>
                        @endif

                        @if($hasVariants)
                            <p class="mt-1.5 text-xs text-slate-400">El precio varía según la variante seleccionada</p>
                        @endif
                    </div>
                    @endif

                    {{-- Disponibilidad en una línea; las variantes la actualizan al elegir --}}
                    <p class="product-stock" data-variant-stock-level data-level="{{ $stockLevel }}" data-default-level="{{ $stockLevel }}">
                        <span class="product-stock-dot" aria-hidden="true"></span>
                        <span
                            class="product-stock-label"
                            data-variant-stock-target
                            data-default-value="{{ $stockLabel }}"
                        >{{ $stockLabel }}</span>
                        @if($stockSyncedAt)
                            <span class="text-xs text-slate-500">{{ $stockFreshnessLabel }}</span>
                        @endif
                    </p>

                    {{-- Formulario de compra (solo con sesión: las variantes llevan precios) --}}
                    @if($canViewPrices)
                    <form
                        id="product-purchase-form"
                        action="{{ route('cart.store') }}"
                        method="POST"
                        data-loading-form
                        data-qty-control
                        data-min-multiple="{{ $stepValue }}"
                        data-default-stock="{{ $defaultStockLimit ?? '' }}"
                        class="space-y-4"
                    >
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <input type="hidden" name="unit_label" value="{{ $unitLabel }}">

                        {{-- Selector de variante --}}
                        @if($hasVariants)
                            <div>
                                <label class="form-label" for="purchase-variant">
                                    Selecciona {{ \Illuminate\Support\Str::lower($variantAttributeName) }}
                                    <span class="text-red-500" aria-hidden="true">*</span>
                                </label>
                                <x-ui.select
                                    id="purchase-variant"
                                    name="variant_id"
                                    required
                                    data-variant-select
                                    :disabled="! $canBuy"
                                >
                                    <option value="">— Seleccionar {{ \Illuminate\Support\Str::lower($variantAttributeName) }} —</option>
                                    @foreach($activeVariants as $variant)
                                        @php
                                            $variantPrices = $variantPriceMap[(int) $variant->id] ?? null;
                                            $variantEffective = (float) ($variantPrices['effective'] ?? $variant->price);
                                            $variantGold = (float) ($variantPrices['gold'] ?? $variant->price);
                                            $variantSilver = (float) ($variantPrices['silver'] ?? $variant->price);
                                            $variantStock = $variant->available_stock;
                                            $variantValue = $variant->attributeValue?->value ?? 'Valor';
                                            $variantStockLabel = is_null($variantStock)
                                                ? 'Stock a confirmar'
                                                : $formatQty($variantStock).' '.((float) $variantStock === 1.0 ? $unitLabelLower : $unitsLabel);
                                        @endphp
                                        <option
                                            value="{{ $variant->id }}"
                                            data-price="{{ $variantEffective }}"
                                            data-price-gold="{{ $variantGold }}"
                                            data-price-silver="{{ $variantSilver }}"
                                            data-stock="{{ $variantStock ?? '' }}"
                                            data-stock-max="{{ is_null($variantStock) ? '' : max(0, (int) floor((float) $variantStock)) }}"
                                            @selected((string) old('variant_id') === (string) $variant->id)
                                        >
                                            {{ $variantValue }} — ${{ number_format($variantEffective, 0, ',', '.') }} · {{ $variantStockLabel }}
                                        </option>
                                    @endforeach
                                </x-ui.select>
                                <x-input-error :messages="$errors->get('variant_id')" />
                            </div>
                        @endif

                        {{-- Cantidad + CTA --}}
                        <div>
                            <label for="purchase-qty" class="sr-only">Cantidad a agregar</label>

                            {{-- Un solo control de compra: bajo 1024 px queda fijo abajo. --}}
                            <div class="product-buy-bar">
                                @if($canBuy)
                                    <p class="product-buy-bar-price">
                                        <span data-variant-mobile-price-target data-default-value="{{ $formattedPrice }}">{{ $formattedPrice }}</span>
                                        <small>{{ $vatLabel }}</small>
                                    </p>
                                @endif
                                @if($canBuy)
                                <div class="inline-flex w-fit shrink-0 items-center rounded-lg border border-slate-300 bg-white">
                                    <button
                                        type="button"
                                        data-qty-step="-1"
                                        class="inline-flex h-11 w-9 sm:w-10 items-center justify-center rounded-l-lg text-lg font-medium text-slate-700 transition hover:bg-slate-100 focus-ring disabled:cursor-not-allowed disabled:opacity-40"
                                        aria-label="Disminuir cantidad"
                                    >−</button>
                                    <input
                                        id="purchase-qty"
                                        type="number"
                                        name="qty"
                                        value="{{ $defaultQty }}"
                                        min="{{ $stepValue }}"
                                        step="{{ $stepValue }}"
                                        @if($defaultStockLimit !== null) max="{{ $defaultStockLimit }}" @endif
                                        inputmode="numeric"
                                        data-qty-input
                                        data-primary-qty
                                        data-shared-qty
                                        class="no-number-spinner w-11 border-0 px-0 sm:w-14 bg-transparent text-center text-base font-bold text-slate-900 focus:ring-0 disabled:opacity-50"
                                        aria-label="Cantidad"
                                    >
                                    <button
                                        type="button"
                                        data-qty-step="1"
                                        class="inline-flex h-11 w-9 sm:w-10 items-center justify-center rounded-r-lg text-lg font-medium text-slate-700 transition hover:bg-slate-100 focus-ring disabled:cursor-not-allowed disabled:opacity-40"
                                        aria-label="Aumentar cantidad"
                                    >+</button>
                                </div>
                                @endif

                                {{-- Botón principal CTA --}}
                                @if(! auth()->user()?->isAdmin() && $product->is_active)
                                    @if($hasVariants)
                                        <x-catalog.stock-alert-button :product="$product" follows-variant class="hidden !min-h-11 !w-auto flex-1" />
                                    @elseif(! $canBuy)
                                        <x-catalog.stock-alert-button :product="$product" class="!min-h-11 !w-auto flex-1" />
                                    @endif
                                @endif
                                @if($canBuy || auth()->user()?->isAdmin() || ! $product->is_active)
                                <button
                                    type="submit"
                                    class="btn btn-primary h-11 flex-1 justify-center gap-2 whitespace-nowrap text-sm font-semibold max-lg:!px-3"
                                    data-loading-label="Agregando..."
                                    @disabled(! $canBuy)
                                >
                                    @if($canBuy)
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 max-sm:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <circle cx="10" cy="20.5" r="1.25"/><circle cx="17.5" cy="20.5" r="1.25"/>
                                            <path d="M3 3h2l2.3 10.2a2 2 0 0 0 2 1.6h7.9a2 2 0 0 0 1.9-1.4L21 7H7.2"/>
                                        </svg>
                                        <span>Agregar<span class="max-sm:hidden"> al pedido</span></span>
                                    @else
                                        No disponible
                                    @endif
                                </button>
                                @endif
                            </div>

                            {{-- Indicadores de múltiplo y no disponible --}}
                            @if($minMultiple > 1)
                                <p class="mt-2 flex items-center gap-1 text-xs text-slate-400">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                                    </svg>
                                    Se vende en múltiplos de {{ $stepValue }} {{ $unitLabelLower }}.
                                </p>
                            @endif

                        </div>
                    </form>
                    @endif

                    @if(! $canBuy)
                        <p class="mt-3 text-sm text-slate-600">
                            Sin inventario inmediato.
                            @if($alternativeProducts->total() > 0)
                                <button type="button" data-tab-target="alternativas" class="focus-ring font-semibold text-brand-dark underline">Ver alternativas con stock ({{ $alternativeProducts->total() }})</button>
                            @elseif($relatedProducts->total() > 0)
                                <a href="#relacionados" class="focus-ring font-semibold text-brand-dark underline">Ver productos relacionados</a>
                            @endif
                        </p>
                    @endif

                    {{-- Entrega: solo si el producto tiene un dato real --}}
                    @if($leadTimeLabel || $etaLabel)
                        <p class="mt-3 text-sm text-slate-600">{{ implode(' · ', array_filter([$leadTimeLabel, $etaLabel])) }}</p>
                    @endif
                </div>

                @include('product.partials.documents')
            </div>
        </section>

        <div class="space-y-5" data-product-tabs>
        {{-- ──────────────────────────────────────────────────────────────
             Pestañas de contenido: solo se muestra un panel a la vez
        ────────────────────────────────────────────────────────────────── --}}
        @if(count($sections) > 1)
        <nav
            class="-mx-3 overflow-x-auto border-y border-slate-200 bg-white/95 backdrop-blur sm:-mx-6 lg:-mx-8"
            aria-label="Información del producto"
        >
            <div class="flex min-w-max items-center px-3 sm:px-6 lg:px-8" role="tablist" aria-label="Información del producto">
                @foreach($sections as $section)
                    <button
                        type="button"
                        id="product-tab-{{ $section['id'] }}"
                        role="tab"
                        aria-controls="product-panel-{{ $section['id'] }}"
                        aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                        tabindex="{{ $loop->first ? '0' : '-1' }}"
                        data-product-tab="{{ $section['id'] }}"
                        data-tab-target="{{ $section['id'] }}"
                        class="inline-flex items-center border-b-2 px-4 py-3.5 text-sm font-semibold transition hover:border-slate-300 hover:text-slate-900 focus-ring rounded-t {{ $loop->first ? 'border-brand-primary text-brand-primary' : 'border-transparent text-slate-500' }}"
                    >
                        {{ $section['label'] }}
                    </button>
                @endforeach
            </div>
        </nav>
        @endif

        {{-- ──────────────────────────────────────────────────────────────
             Sección: Descripción
        ────────────────────────────────────────────────────────────────── --}}
        <section id="product-panel-descripcion" role="tabpanel" aria-labelledby="product-tab-descripcion" data-tab-panel="descripcion" class="card overflow-hidden">
            <div class="border-b border-slate-100 px-4 py-3 sm:px-6">
                <h2 class="text-base font-bold text-slate-950">Descripción del producto</h2>
            </div>
            <div class="px-4 py-4 sm:px-6 sm:py-5">
                @if(blank($product->description))
                    <div class="flex items-start gap-3 rounded-xl border border-dashed border-slate-200 bg-slate-50 px-5 py-4">
                        <svg xmlns="http://www.w3.org/2000/svg" class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        <div>
                            <p class="text-sm font-semibold text-slate-700">Sin descripción comercial</p>
                            <p class="mt-0.5 text-sm text-slate-500">
                                Consulta los documentos adjuntos para validar la compra o contacta a tu asesor comercial.
                            </p>
                        </div>
                    </div>
                @else
                    @include('product.partials.description')
                @endif
            </div>
        </section>

        @if($alternativeProducts->total() > 0)
        <div id="product-panel-alternativas" role="tabpanel" aria-labelledby="product-tab-alternativas" data-tab-panel="alternativas" hidden>
            <x-catalog.product-grid-section
                id="alternativas"
                title="Alternativas con stock"
                subtitle="Productos parecidos de la misma categoría, disponibles ahora"
                :products="$alternativeProducts"
                empty-message="No hay alternativas registradas para este producto."
                list-key="alternatives"
                :pricing-mode="$pricingMode"
                :tier="$distributorTier"
            />
        </div>
        @endif
        </div>

        {{-- Productos relacionados siempre visibles debajo de las pestañas --}}
        <x-catalog.product-grid-section
            id="relacionados"
            title="Productos relacionados"
            subtitle="De la misma categoría · Ideal para compra de reposición"
            :products="$relatedProducts"
            empty-message="No hay productos relacionados disponibles para esta categoría."
            list-key="related"
            :pricing-mode="$pricingMode"
            :tier="$distributorTier"
        />

    @include('catalog._floating-support-cards')
    </div>

    <x-catalog.stock-alert-modal />

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            // ── Galería de imágenes ──────────────────────────────────────
            const galleryThumbs = Array.from(document.querySelectorAll('[data-product-thumb]'));
            const mainImage = document.querySelector('[data-product-main-image]');

            galleryThumbs.forEach((thumb) => {
                thumb.addEventListener('click', () => {
                    if (mainImage) {
                        mainImage.classList.remove('hidden');
                        mainImage.nextElementSibling?.classList.add('hidden');
                        mainImage.src = thumb.dataset.src || mainImage.src;
                        mainImage.alt = thumb.dataset.alt || mainImage.alt;
                        mainImage.width = Number(thumb.dataset.width || mainImage.width || 0);
                        mainImage.height = Number(thumb.dataset.height || mainImage.height || 0);

                        if (thumb.dataset.srcset) {
                            mainImage.srcset = thumb.dataset.srcset;
                            mainImage.sizes = thumb.dataset.sizes || '';
                        } else {
                            mainImage.removeAttribute('srcset');
                            mainImage.removeAttribute('sizes');
                        }
                    }

                    galleryThumbs.forEach((item) => {
                        item.classList.remove('border-brand-primary', 'shadow-sm');
                        item.classList.add('border-slate-200');
                    });

                    thumb.classList.remove('border-slate-200');
                    thumb.classList.add('border-brand-primary', 'shadow-sm');
                });
            });

            // ── Variantes: precio y stock dinámicos ──────────────────────
            const variantSelect = document.querySelector('[data-variant-select]');
            const priceTargets = Array.from(document.querySelectorAll('[data-variant-price-target]'));
            const mobilePriceTargets = Array.from(document.querySelectorAll('[data-variant-mobile-price-target]'));
            const goldTargets = Array.from(document.querySelectorAll('[data-variant-gold-target], [data-variant-mobile-gold-target]'));
            const silverTargets = Array.from(document.querySelectorAll('[data-variant-silver-target], [data-variant-mobile-silver-target]'));
            const savingsTarget = document.querySelector('[data-variant-savings-target]');
            const stockTarget = document.querySelector('[data-variant-stock-target]');
            const stockLevelTarget = document.querySelector('[data-variant-stock-level]');
            const unitLabel = @json($unitLabelLower);
            const unitsLabel = @json($unitsLabel);
            const savingsTemplate = savingsTarget?.dataset.savingsTemplate || 'Ahorras :amount';

            const formatMoney = (value) => `$${Number(value).toLocaleString('es-CO', { maximumFractionDigits: 0 })}`;
            const formatStock = (value) => {
                const parsed = Number(value);
                if (!Number.isFinite(parsed)) return 'Disponibilidad a confirmar';
                if (parsed <= 0) return 'Sin stock';
                const amount = parsed.toLocaleString('es-CO', { maximumFractionDigits: 2 });
                return parsed === 1 ? `1 ${unitLabel} disponible` : `${amount} ${unitsLabel} disponibles`;
            };

            const setTargets = (targets, value) => {
                targets.forEach((el) => {
                    el.textContent = value;
                });
            };

            const refreshVariantSummary = () => {
                if (!variantSelect) return;

                const selected = variantSelect.selectedOptions[0];
                const hasSelection = selected && selected.value;

                if (!hasSelection) {
                    priceTargets.forEach((el) => { el.textContent = el.dataset.defaultValue || ''; });
                    mobilePriceTargets.forEach((el) => { el.textContent = el.dataset.defaultValue || ''; });
                    goldTargets.forEach((el) => { el.textContent = el.dataset.defaultValue || ''; });
                    silverTargets.forEach((el) => { el.textContent = el.dataset.defaultValue || ''; });
                    if (savingsTarget) savingsTarget.textContent = savingsTarget.dataset.defaultValue || '';
                    if (stockTarget) stockTarget.textContent = stockTarget?.dataset.defaultValue || '';
                    if (stockLevelTarget) stockLevelTarget.dataset.level = stockLevelTarget.dataset.defaultLevel;
                    return;
                }

                const price = Number(selected.dataset.price || 0);
                const gold = Number(selected.dataset.priceGold || price);
                const silver = Number(selected.dataset.priceSilver || price);
                const stock = selected.dataset.stock;
                const stockUnknown = stock === '' || stock === undefined;
                const stockText = stockUnknown ? 'Disponibilidad a confirmar' : formatStock(stock);
                const formattedPrice = formatMoney(price);
                const formattedGold = formatMoney(gold);
                const formattedSilver = formatMoney(silver);
                const savings = Math.max(0, silver - gold);
                const savingsText = savingsTemplate.replace(':amount', formatMoney(savings));

                setTargets(priceTargets, formattedPrice);
                setTargets(mobilePriceTargets, formattedPrice);
                setTargets(goldTargets, formattedGold);
                setTargets(silverTargets, formattedSilver);
                if (savingsTarget) savingsTarget.textContent = savingsText;
                if (stockTarget) stockTarget.textContent = stockText;
                if (stockLevelTarget) stockLevelTarget.dataset.level = stockUnknown ? 'check' : (Number(stock) > 10 ? 'ok' : 'low');
            };

            // ── Control de cantidad ──────────────────────────────────────
            const qtyRoots = Array.from(document.querySelectorAll('[data-qty-control]'));
            const sharedInputs = Array.from(document.querySelectorAll('[data-shared-qty]'));

            const parseValue = (rawValue, fallback = 1) => {
                const normalized = String(rawValue ?? '').replace(',', '.');
                const value = Number(normalized);
                return Number.isFinite(value) ? value : fallback;
            };

            const formatQtyVal = (value) => String(Math.max(1, Math.round(value)));

            const normalizeQty = (value, minValue, multiple) => {
                if (!Number.isFinite(value) || value <= 0) return minValue;
                const base = Math.max(minValue, value);
                return Math.ceil(base / multiple) * multiple;
            };

            const parseStockLimit = (value) => {
                if (value === '' || value === null || value === undefined) return null;
                const parsed = Number(value);
                if (!Number.isFinite(parsed)) return null;
                return Math.max(0, Math.floor(parsed));
            };

            const activeStockLimit = () => {
                if (variantSelect) {
                    const selected = variantSelect.selectedOptions[0];
                    if (selected && selected.value) {
                        return parseStockLimit(selected.dataset.stockMax);
                    }
                }

                const primaryRoot = qtyRoots[0];
                return parseStockLimit(primaryRoot?.dataset.defaultStock);
            };

            const syncMaxAttributes = (limit) => {
                sharedInputs.forEach((input) => {
                    if (limit === null) {
                        input.removeAttribute('max');
                        return;
                    }

                    input.max = String(limit);
                });
            };

            const syncQtyInputs = (value) => {
                sharedInputs.forEach((input) => { input.value = formatQtyVal(value); });
            };

            const applyQty = (requestedValue, root) => {
                const input = root.querySelector('[data-qty-input]');
                if (!input || input.disabled) return;
                const multiple = Math.max(1, Math.round(parseValue(root.dataset.minMultiple, 1)));
                const minValue = Math.max(multiple, parseValue(input.min || multiple, multiple));
                const stockLimit = activeStockLimit();
                syncMaxAttributes(stockLimit);

                let normalizedValue = normalizeQty(requestedValue, minValue, multiple);
                if (stockLimit !== null) {
                    normalizedValue = Math.min(normalizedValue, stockLimit);
                }

                syncQtyInputs(normalizedValue);
            };

            variantSelect?.addEventListener('change', () => {
                refreshVariantSummary();

                const primaryRoot = qtyRoots[0];
                if (!primaryRoot) return;

                const primaryInput = primaryRoot.querySelector('[data-qty-input]');
                applyQty(parseValue(primaryInput?.value, parseValue(primaryInput?.min, 1)), primaryRoot);
            });
            refreshVariantSummary();

            qtyRoots.forEach((root) => {
                const input = root.querySelector('[data-qty-input]');
                if (!input || input.disabled) return;

                root.querySelectorAll('[data-qty-step]').forEach((button) => {
                    button.addEventListener('click', () => {
                        const currentValue = parseValue(input.value, parseValue(input.min, 1));
                        const direction = Number(button.dataset.qtyStep || 0);
                        const multiple = Math.max(1, Math.round(parseValue(root.dataset.minMultiple, 1)));
                        applyQty(currentValue + (direction * multiple), root);
                    });
                });

                input.addEventListener('change', () => applyQty(parseValue(input.value, parseValue(input.min, 1)), root));
                input.addEventListener('blur', () => applyQty(parseValue(input.value, parseValue(input.min, 1)), root));
            });

            const primaryQtyInput = document.querySelector('[data-primary-qty]');
            if (primaryQtyInput) {
                const primaryRoot = primaryQtyInput.closest('[data-qty-control]');
                if (primaryRoot) applyQty(parseValue(primaryQtyInput.value, parseValue(primaryQtyInput.min, 1)), primaryRoot);
            }

            // ── Pestañas de información del producto ─────────────────────
            const tabsRoot = document.querySelector('[data-product-tabs]');
            const tabButtons = Array.from(document.querySelectorAll('[data-product-tab]'));
            const tabPanels = Array.from(document.querySelectorAll('[data-tab-panel]'));
            const validTabs = tabPanels.map((panel) => panel.dataset.tabPanel).filter(Boolean);

            const activateTab = (id, { moveFocus = false, scrollToTabs = false } = {}) => {
                if (!validTabs.includes(id)) return;

                tabPanels.forEach((panel) => {
                    panel.hidden = panel.dataset.tabPanel !== id;
                });

                tabButtons.forEach((button) => {
                    const isActive = button.dataset.productTab === id;
                    button.setAttribute('aria-selected', isActive ? 'true' : 'false');
                    button.tabIndex = isActive ? 0 : -1;
                    button.classList.toggle('border-brand-primary', isActive);
                    button.classList.toggle('text-brand-primary', isActive);
                    button.classList.toggle('border-transparent', !isActive);
                    button.classList.toggle('text-slate-500', !isActive);
                    if (isActive && moveFocus) button.focus();
                });

                if (window.history?.replaceState) {
                    const currentUrl = new URL(window.location.href);
                    currentUrl.hash = id;
                    window.history.replaceState(null, '', currentUrl);
                }

                if (scrollToTabs && tabsRoot) {
                    tabsRoot.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            };

            document.querySelectorAll('[data-tab-target]').forEach((trigger) => {
                trigger.addEventListener('click', () => {
                    activateTab(trigger.dataset.tabTarget, {
                        scrollToTabs: !trigger.hasAttribute('data-product-tab'),
                    });
                });
            });

            tabButtons.forEach((button, index) => {
                button.addEventListener('keydown', (event) => {
                    let nextIndex = null;
                    if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabButtons.length;
                    if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabButtons.length) % tabButtons.length;
                    if (event.key === 'Home') nextIndex = 0;
                    if (event.key === 'End') nextIndex = tabButtons.length - 1;
                    if (nextIndex === null) return;

                    event.preventDefault();
                    activateTab(tabButtons[nextIndex].dataset.productTab, { moveFocus: true });
                });
            });

            const initialTab = window.location.hash.replace('#', '');
            activateTab(validTabs.includes(initialTab) ? initialTab : 'descripcion');

            // ── Copiar SKU al portapapeles ────────────────────────────────
            const copySkuBtn = document.querySelector('[data-copy-sku]');
            if (copySkuBtn) {
                const iconCopy = `<svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>`;
                const iconCheck = `<svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>`;

                copySkuBtn.addEventListener('click', async () => {
                    const value = copySkuBtn.dataset.value || '';
                    try {
                        await navigator.clipboard.writeText(value);
                        copySkuBtn.innerHTML = iconCheck;
                        copySkuBtn.classList.add('border-emerald-300', 'bg-emerald-50');
                        setTimeout(() => {
                            copySkuBtn.innerHTML = iconCopy;
                            copySkuBtn.classList.remove('border-emerald-300', 'bg-emerald-50');
                        }, 1800);
                    } catch {
                        // portapapeles no disponible, falla silenciosa
                    }
                });
            }
        });
    </script>
</x-app-layout>
