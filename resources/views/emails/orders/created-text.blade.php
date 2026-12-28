{{ $heading }}: {{ $order->oc_number }}

{!! $intro !!}

Resumen:
- Distribuidor: {{ $order->distributor?->name ?? '-' }}
- Razón social: {{ $order->company_name }}
- NIT / Cédula: {{ $order->company_nit ?? '-' }}
- Contacto: {{ $order->contact_name }}
- Teléfono: {{ $order->phone ?: '-' }}
- Correo: {{ $order->contact_email ?? '-' }}
- Ciudad: {{ $order->city ?? '-' }}{{ $order->department ? ' / '.$order->department : '' }}
- Total: ${{ number_format((float) $order->total_amount, 0, ',', '.') }}
- Notas: {{ $order->notes ?: 'Sin notas' }}

El PDF va adjunto.

Ver el pedido: {!! $orderUrl !!}
