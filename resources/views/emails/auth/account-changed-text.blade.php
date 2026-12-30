{!! $title !!}

Hola {!! $recipientName !!},

@if($emailChanged)
El {{ $when }} se cambió el correo con el que entras al Portal de Distribuidores. Este correo ya no sirve para entrar.

Si fuiste tú, no tienes que hacer nada.
Si no fuiste tú, escríbenos ya para recuperar tu cuenta{!! $supportUrl ? ': '.$supportUrl : '.' !!}
@else
El {{ $when }} se cambió tu contraseña del Portal de Distribuidores. La cuenta se cerró en los demás equipos.

Si fuiste tú, no tienes que hacer nada.
Si no fuiste tú, cambia la contraseña ahora: así sacas del portal a quien haya entrado.
{!! $resetUrl !!}
@endif

Import Corporal Medical SAS
