@props(['order', 'idPrefix' => 'dispatch', 'required' => false])

{{--
Component contract:
- Props: order, idPrefix for unique ids, required tracking number.
- Use for: tracking number and carrier when dispatching or correcting a shipment (admin).
- Notes: resources/js/orders/shipping-fields.js suggests the carrier; ShippingCarrier decides it when saving.
--}}
<div {{ $attributes->merge(['class' => 'space-y-3']) }} data-shipping-fields data-carriers="{{ json_encode(\App\Modules\Shared\Enums\ShippingCarrier::prefixLabels()) }}">
    <div>
        <label class="form-label" for="{{ $idPrefix }}-tracking">Número de guía</label>
        <x-ui.input :id="$idPrefix.'-tracking'" name="tracking_number" :value="old('tracking_number', $order->tracking_number)" autocomplete="off" maxlength="80" placeholder="Ejemplo: 2258298191" :required="$required" data-tracking-number />
        <x-input-error :messages="$errors->get('tracking_number')" />
    </div>
    <div>
        <label class="form-label" for="{{ $idPrefix }}-carrier">Transportadora</label>
        <x-ui.input :id="$idPrefix.'-carrier'" name="shipping_carrier" :value="old('shipping_carrier', $order->shippingCarrierLabel())" autocomplete="off" maxlength="40" :list="$idPrefix.'-carriers'" placeholder="Se sugiere con la guía" data-shipping-carrier />
        <datalist id="{{ $idPrefix }}-carriers">
            @foreach(\App\Modules\Shared\Enums\ShippingCarrier::cases() as $carrier)
                <option value="{{ $carrier->label() }}"></option>
            @endforeach
        </datalist>
        <x-input-error :messages="$errors->get('shipping_carrier')" />
    </div>
</div>
