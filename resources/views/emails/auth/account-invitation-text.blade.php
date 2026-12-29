Tu cuenta del Portal de Distribuidores está lista.

Hola {!! $user->name !!},

@if($companyName)
Creamos la cuenta de {!! $companyName !!}. Crea tu contraseña para ver tus precios y hacer pedidos:
@else
Creamos tu cuenta de administrador. Crea tu contraseña para entrar al panel:
@endif
{!! $acceptUrl !!}

Usuario: {!! $user->email !!}
El enlace sirve durante {{ $days }} días.
@if($advisor?->validName())
Si tienes dudas, escríbele a tu asesor {!! $advisor->validName() !!}{!! $advisor->validEmail() ? ': '.$advisor->validEmail() : '' !!}.
@endif

Import Corporal Medical SAS
