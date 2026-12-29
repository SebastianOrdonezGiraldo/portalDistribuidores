{!! $heading !!}

Hola {!! $order->contact_name !!},

{!! $messageText !!}

@foreach($rows as $label => $value)
- {!! $label !!}: {!! $value !!}
@endforeach

@if($paymentHint)
Nos enviaste un comprobante de pago. Escríbele a tu asesor para acordar qué hacer con ese dinero.

@endif
@if($advisorName || $advisorEmail || $advisorWhatsappUrl)
Tu asesor: {!! collect([$advisorName, $advisorWhatsappUrl, $advisorEmail])->filter()->implode(' · ') !!}
@endif
@if($orderUrl)
Ver mi pedido: {!! $orderUrl !!}
@endif

Import Corporal Medical SAS
