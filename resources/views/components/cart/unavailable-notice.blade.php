{{--
Component contract:
- Props: lines from CartService::unavailableLines().
- Tells the buyer which products left the catalog and are not part of the order.
- Render outside any form: it carries its own.
--}}
@props(['lines'])

@if($lines->isNotEmpty())
    <div {{ $attributes->class('cart-unavailable') }} role="status">
        <div class="min-w-0">
            <p class="font-semibold">
                {{ $lines->count() === 1 ? 'Un producto ya no está disponible y no va en este pedido' : $lines->count().' productos ya no están disponibles y no van en este pedido' }}
            </p>
            <ul class="mt-1 space-y-0.5">
                @foreach($lines as $line)
                    <li>{{ $line['name'] }} · SKU {{ $line['sku'] }} · {{ $line['qty'] }} {{ $line['qty'] === 1 ? 'unidad' : 'unidades' }}@if($line['needs_quote']) · consulta el precio con tu asesor @endif</li>
                @endforeach
            </ul>
        </div>
        <form action="{{ route('cart.update') }}" method="POST" class="shrink-0">
            @csrf
            @method('PATCH')
            @foreach($lines as $line)
                <input type="hidden" name="quantities[{{ $line['line_key'] }}]" value="0">
            @endforeach
            <button type="submit" class="btn btn-secondary">Entendido, quitar</button>
        </form>
    </div>
@endif
