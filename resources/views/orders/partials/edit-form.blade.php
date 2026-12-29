{{--
View contract:
- Source: admin/orders/edit and empresa/orders/edit.
- Expects: $order with items, $departments, $catalogOptions, $pricingRule, $updateUrl, $cancelUrl and $lockIdentity (legal name and NIT read-only).
- Owns: shared order edit form. resources/js/orders/order-edit.js adds products and keeps the new total up to date.
- Notes: products already quoted keep their price; with the receipt sent the products cannot change (Order::paymentLocksItems).
  Editable-state checks stay in the controllers and OrderEditor; validation in UpdateOrderRequest.
--}}
@php
    $itemsLocked = $order->paymentLocksItems();
    $tier = $pricingRule['gold'] ? \App\Modules\Shared\Enums\DistributorTier::Gold : \App\Modules\Shared\Enums\DistributorTier::Silver;
    $money = fn (float|int|string|null $value): string => '$'.number_format((float) $value, 0, ',', '.');
    $newItems = collect(old('new_items', []))
        ->filter(fn ($row) => is_array($row) && filled($row['catalog_ref'] ?? null))
        ->map(fn ($row) => ['ref' => (string) $row['catalog_ref'], 'qty' => max(0, (int) ($row['qty'] ?? 1))])
        ->values();
@endphp

<form action="{{ $updateUrl }}" method="POST" class="order-edit" data-order-edit data-loading-form data-current-total="{{ (float) $order->total_amount }}">
    @csrf
    @method('PUT')

    <div class="min-w-0 space-y-4">
        <x-ui.card>
            <h2 class="card-title">Productos</h2>

            @if($itemsLocked)
                <p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    El comprobante ya se envió por {{ $money($order->total_amount) }}, así que los productos y las cantidades no se pueden cambiar. Sí puedes corregir los datos de contacto y entrega.
                </p>
                <ul class="mt-3 divide-y divide-slate-200">
                    @foreach($order->items as $item)
                        <li class="flex items-baseline justify-between gap-3 py-2 text-sm">
                            <span class="min-w-0"><span class="font-medium text-slate-900">{{ $item->product_name_snapshot }}</span> <span class="text-slate-500">{{ $item->sku_snapshot }}@if($item->variant_value_snapshot) · {{ $item->variant_value_snapshot }}@endif</span></span>
                            <span class="shrink-0 tabular-nums text-slate-700">{{ (int) $item->qty }} × {{ $money($item->price_each) }}</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="mt-1 text-sm text-slate-600">Lo que ya estaba cotizado conserva su precio. Lo que agregues entra al precio de hoy.</p>

                <div class="relative mt-4" data-product-picker>
                    <label class="form-label" for="order-product-search">Agregar producto</label>
                    <x-ui.input id="order-product-search" type="search" autocomplete="off" placeholder="Escribe el nombre o el código"
                        role="combobox" aria-expanded="false" aria-controls="order-product-results" aria-autocomplete="list" data-product-search />
                    <ul id="order-product-results" role="listbox" aria-label="Productos encontrados" class="order-edit__results hidden" data-product-results></ul>
                </div>

                <div class="mt-4" data-order-lines>
                    @foreach($order->items as $item)
                        @php
                            $index = $loop->index;
                            $prices = $item->quotedPrices($tier);
                            $qtyValue = (int) old("items.{$index}.qty", (int) $item->qty);
                            $lineErrors = array_merge($errors->get("items.{$index}.qty"), $errors->get("items.{$index}.unit_label"));
                        @endphp
                        <div class="order-edit__line" data-order-line
                            data-ref="{{ $item->product_variant_id ? 'v:'.$item->product_variant_id : 'p:'.$item->product_id }}"
                            data-gold="{{ (float) $prices['gold'] }}" data-silver="{{ (float) $prices['silver'] }}" data-original-qty="{{ (int) $item->qty }}">
                            <input type="hidden" name="items[{{ $index }}][id]" value="{{ $item->id }}">
                            <div class="order-edit__product">
                                <p class="font-medium text-slate-900">{{ $item->product_name_snapshot }}</p>
                                <p class="text-xs text-slate-500">{{ $item->sku_snapshot }}@if($item->variant_value_snapshot) · {{ $item->variant_attribute_snapshot ?? 'Variante' }}: {{ $item->variant_value_snapshot }}@endif · <span data-line-price>{{ $money($item->price_each) }}</span> c/u</p>
                            </div>
                            <div class="order-edit__qty">
                                <x-ui.input type="number" min="0" step="1" inputmode="numeric" name="items[{{ $index }}][qty]" :value="$qtyValue" required data-line-qty aria-label="Cantidad de {{ $item->product_name_snapshot }}" />
                                <input name="items[{{ $index }}][unit_label]" value="{{ old("items.{$index}.unit_label", $item->unit_label) }}" maxlength="40" required class="order-edit__unit focus-ring" aria-label="Unidad de {{ $item->product_name_snapshot }}">
                            </div>
                            <strong class="order-edit__subtotal" data-line-subtotal>{{ $money($qtyValue * (float) $item->price_each) }}</strong>
                            <button type="button" class="order-edit__remove focus-ring" data-line-remove>Quitar</button>
                            <x-input-error :messages="$lineErrors" />
                        </div>
                    @endforeach
                </div>
                <x-input-error :messages="array_merge($errors->get('items'), $errors->get('new_items'), $errors->get('new_items.*.qty') ? ['Revisa las cantidades de los productos agregados.'] : [])" class="mt-3" />

                <template id="new-item-template">
                    <div class="order-edit__line" data-order-line data-new-line>
                        <input type="hidden" name="new_items[__INDEX__][catalog_ref]" data-new-ref>
                        <input type="hidden" name="new_items[__INDEX__][unit_label]" value="unidades">
                        <div class="order-edit__product">
                            <p class="font-medium text-slate-900"><span data-new-name></span> <span class="ml-1 rounded bg-emerald-50 px-1.5 py-0.5 text-xs font-medium text-emerald-800">Nuevo</span></p>
                            <p class="text-xs text-slate-500"><span data-new-meta></span> · <span data-line-price></span> c/u · <span data-new-line-stock aria-live="polite"></span></p>
                        </div>
                        <div class="order-edit__qty"><input type="number" min="0" step="1" inputmode="numeric" name="new_items[__INDEX__][qty]" value="1" class="form-input" data-line-qty></div>
                        <strong class="order-edit__subtotal" data-line-subtotal></strong>
                        <button type="button" class="order-edit__remove focus-ring" data-line-remove>Quitar</button>
                    </div>
                </template>
                <script type="application/json" data-order-edit-data>@json(['options' => $catalogOptions, 'rule' => $pricingRule, 'added' => $newItems], JSON_HEX_TAG | JSON_HEX_AMP)</script>
            @endif
        </x-ui.card>

        <x-ui.card>
            <h2 class="card-title">Contacto y entrega</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                @if($lockIdentity)
                    <dl class="grid gap-3 text-sm sm:col-span-2 sm:grid-cols-2">
                        <div>
                            <dt class="text-slate-500">Razón social</dt>
                            <dd class="break-words font-semibold text-slate-900">{{ $order->company_name }}</dd>
                        </div>
                        <div>
                            <dt class="text-slate-500">NIT / Cédula</dt>
                            <dd class="font-semibold text-slate-900">{{ $order->company_nit }}</dd>
                        </div>
                    </dl>
                @else
                    <div>
                        <label class="form-label" for="company_name">Razón social *</label>
                        <x-ui.input id="company_name" name="company_name" :value="old('company_name', $order->company_name)" required />
                        <x-input-error :messages="$errors->get('company_name')" />
                    </div>
                    <div>
                        <label class="form-label" for="company_nit">NIT / Cédula *</label>
                        <x-ui.input id="company_nit" name="company_nit" :value="old('company_nit', $order->company_nit)" inputmode="numeric" pattern="[0-9]+" required />
                        <x-input-error :messages="$errors->get('company_nit')" />
                    </div>
                @endif
                @foreach([
                    ['contact_name', 'Nombre de contacto', 'text'],
                    ['contact_email', 'Correo de contacto', 'email'],
                    ['phone', 'Teléfono', 'tel'],
                    ['company_address', 'Dirección', 'text'],
                    ['city', 'Ciudad', 'text'],
                ] as [$field, $label, $type])
                    <div>
                        <label class="form-label" for="{{ $field }}">{{ $label }} *</label>
                        <x-ui.input :id="$field" :type="$type" :name="$field" :value="old($field, $order->{$field})" required />
                        <x-input-error :messages="$errors->get($field)" />
                    </div>
                @endforeach
                <div>
                    <label class="form-label" for="department">Departamento *</label>
                    <x-ui.select id="department" name="department" required>
                        <option value="">Selecciona un departamento</option>
                        @foreach($departments as $department)
                            <option value="{{ $department }}" @selected(old('department', $order->department) === $department)>{{ $department }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-input-error :messages="$errors->get('department')" />
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label" for="notes">Observaciones</label>
                    <x-ui.textarea id="notes" name="notes" rows="3">{{ old('notes', $order->notes) }}</x-ui.textarea>
                    <x-input-error :messages="$errors->get('notes')" />
                </div>
            </div>
        </x-ui.card>
    </div>

    <aside class="order-edit__summary">
        <div class="min-w-0">
            @if($itemsLocked)
                <p class="text-xs text-slate-600">Total</p>
                <p class="text-xl font-semibold tabular-nums text-slate-900 lg:text-2xl">{{ $money($order->total_amount) }}</p>
            @else
                <p class="text-xs text-slate-600" data-total-label>Total</p>
                <p class="text-xl font-semibold tabular-nums text-slate-900 lg:text-2xl" data-new-total aria-live="polite">{{ $money($order->total_amount) }}</p>
                <p class="hidden text-xs text-slate-600" data-total-change>Antes {{ $money($order->total_amount) }} <span class="font-semibold" data-total-difference></span></p>
            @endif
        </div>
        <div class="flex shrink-0 items-center gap-2 lg:mt-4 lg:flex-col lg:items-stretch">
            <a href="{{ $cancelUrl }}" class="btn btn-secondary justify-center lg:order-2">Cancelar</a>
            <x-ui.button type="submit" variant="primary" class="justify-center"><span>Guardar<span class="max-lg:hidden"> cambios</span></span></x-ui.button>
        </div>
    </aside>
</form>
