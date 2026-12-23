{{ $heading }}

{!! $messageText !!}
@if($missingReceipt)

No pudimos adjuntar el archivo del comprobante. Ábrelo desde el pedido; si tampoco se ve, pídeselo de nuevo al cliente.
@endif

@foreach($rows as $label => $value)
{{ $label }}: {!! $value !!}
@endforeach

{{ $ctaLabel }}: {!! $orderUrl !!}
