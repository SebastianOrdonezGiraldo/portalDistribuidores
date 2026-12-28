{{--
Partial of admin/products/form: one variant with its prices and stock.
- Expects: $index (number, or __INDEX__ inside the template that product-form.js copies), $row, $amount, $isContaPymeStockManaged.
--}}
<div class="product-variant" data-variant-row data-price-pair>
    <div class="col-span-2 sm:col-span-1">
        <label class="form-label" for="variant-value-{{ $index }}">Variante</label>
        <x-ui.input id="variant-value-{{ $index }}" name="variants[{{ $index }}][value]" :value="data_get($row, 'value')" placeholder="Ej. Rojo, Talla M" />
        <x-input-error :messages="$errors->get('variants.'.$index.'.value')" />
    </div>
    <div>
        <label class="form-label" for="variant-price-{{ $index }}">Precio Oro</label>
        <x-ui.input id="variant-price-{{ $index }}" name="variants[{{ $index }}][price]" type="text" inputmode="decimal" autocomplete="off" :value="$amount(data_get($row, 'price'))" data-amount data-gold-price />
        <x-input-error :messages="$errors->get('variants.'.$index.'.price')" />
    </div>
    <div>
        <label class="form-label" for="variant-silver-price-{{ $index }}">Precio Plata</label>
        <x-ui.input id="variant-silver-price-{{ $index }}" name="variants[{{ $index }}][silver_price]" type="text" inputmode="decimal" autocomplete="off" :value="$amount(data_get($row, 'silver_price'))" data-amount data-silver-price />
        <x-input-error :messages="$errors->get('variants.'.$index.'.silver_price')" />
    </div>
    <div>
        <label class="form-label" for="variant-stock-{{ $index }}">Existencias</label>
        <x-ui.input id="variant-stock-{{ $index }}" name="variants[{{ $index }}][stock]" type="text" inputmode="decimal" autocomplete="off" :value="$amount(data_get($row, 'stock'))" placeholder="Opcional" :disabled="$isContaPymeStockManaged" data-amount data-variant-stock-input />
        <x-input-error :messages="$errors->get('variants.'.$index.'.stock')" />
    </div>
    <button type="button" class="product-variant__remove" data-variant-remove-row>Quitar</button>
    <p class="col-span-full text-xs font-medium text-amber-800" data-price-notice hidden></p>
</div>
