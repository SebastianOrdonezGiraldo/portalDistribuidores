Hola {{ $order->contact_name }},

@if($awaitsReceipt)
Registramos tu pedido {{ $order->oc_number }} y reservamos las unidades.

Transfiere el valor exacto y sube el comprobante{{ $deadline ? ' antes de '.$deadline : '' }}. Si no llega a tiempo, el pedido se cancela y las unidades se liberan.

- Valor a transferir: {{ $amount }}
- Pagas con: {{ $order->payment_method->label() }}
@if($account)
- {{ $account['label'] }}: {{ $account['value'] }}
@endif
@foreach($methodLines as $line)
- {{ $line }}
@endforeach

Subir comprobante: {!! $actionUrl !!}
@else
Registramos tu pedido {{ $order->oc_number }}.

- Total: {{ $amount }}
- Estado del pago: {{ $order->payment_status->label() }}

Ver pedido: {!! $actionUrl !!}
@endif

Adjuntamos el PDF con el detalle de los productos.

Import Corporal Medical SAS
