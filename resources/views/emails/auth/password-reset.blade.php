@extends('emails.layouts.base')

@section('title', 'Cambia tu contraseña | Portal Distribuidores')
@section('preheader', 'Abre el enlace y escribe tu contraseña nueva.')
@section('heading', 'Cambia tu contraseña')

@section('content')
    <p style="margin: 0 0 12px;">
        Hola {{ $user->name }},
    </p>

    <p style="margin: 0 0 12px;">
        Con este enlace puedes escribir una contraseña nueva para entrar al Portal de Distribuidores. Sirve durante {{ $minutes }} minutos.
    </p>

    <p style="margin: 0;">
        Si no necesitas cambiarla, ignora este correo: tu contraseña actual sigue funcionando.
    </p>
@endsection

@section('cta')
    <a href="{{ $resetUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 18px; background-color: #36b1bb; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; border-radius: 8px;">
        Cambiar mi contraseña
    </a>
@endsection
