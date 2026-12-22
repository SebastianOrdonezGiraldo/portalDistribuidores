Hola {{ $order->contact_name }},

@if($kind === 'validated')
Confirmamos que el pago de tu pedido {{ $order->oc_number }} fue validado. Continuaremos con la gestión comercial y el despacho.
@elseif($kind === 'rejected')
El comprobante de pago de tu pedido {{ $order->oc_number }} fue rechazado.
@if($reason)
Motivo: {{ $reason }}
@endif
Si ya transferiste, no pagues de nuevo. Sube otro comprobante {{ $deadline ? 'antes de '.$deadline : 'cuanto antes' }}: {!! $orderUrl !!}
Si no llega a tiempo, el pedido se cancela y las unidades se liberan.
@elseif($kind === 'expired')
El plazo para completar el pago de tu pedido {{ $order->oc_number }} venció y la reserva de inventario se liberó. Arma un nuevo pedido en: {{ $catalogUrl }}
@else
Hay una actualización sobre el pago de tu pedido {{ $order->oc_number }}.
@endif

Equipo ICMTHERAPY
