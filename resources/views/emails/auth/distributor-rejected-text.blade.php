No pudimos aprobar tu solicitud de acceso al Portal de Distribuidores.

Hola {{ $user->name }},

Revisamos la solicitud de {{ $distributor->name }} y por ahora no pudimos aprobar su acceso.
@if($distributor->rejection_reason)

Motivo: {{ $distributor->rejection_reason }}
@endif

Si crees que es un error o ya tienes lo que falta, escríbenos a {{ $contactEmail }}.

Import Corporal Medical SAS
