{{ $reactivated ? 'Tu acceso está activo de nuevo en el Portal de Distribuidores.' : 'Tu cuenta ya está activa en el Portal de Distribuidores.' }}

Hola {{ $user->name }},

{!! $reactivated ? 'Reactivamos el acceso de '.$distributor->name.'. Entra con el mismo usuario y contraseña de siempre.' : 'Tu cuenta asociada a '.$distributor->name.' fue activada exitosamente.' !!}

Usuario: {{ $user->email }}
Portal: {{ $loginUrl }}

Si no recuerdas tu contraseña, restablécela aquí:
{{ $resetPasswordUrl }}

Import Corporal Medical SAS
