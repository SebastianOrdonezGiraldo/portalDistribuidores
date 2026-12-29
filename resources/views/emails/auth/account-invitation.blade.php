@extends('emails.layouts.base')

@section('title', 'Crea tu contraseña | Portal Distribuidores')
@section('preheader', 'Tu cuenta del portal está lista. Solo falta tu contraseña.')
@section('heading', 'Tu cuenta está lista')

@section('content')
    <p style="margin: 0 0 12px;">
        Hola {{ $user->name }},
    </p>

    <p style="margin: 0 0 12px;">
        @if($companyName)
            Creamos la cuenta de <strong>{{ $companyName }}</strong> en el Portal de Distribuidores. Crea tu contraseña para ver tus precios y hacer pedidos.
        @else
            Creamos tu cuenta de administrador en el Portal de Distribuidores. Crea tu contraseña para entrar al panel.
        @endif
    </p>

    <p style="margin: 0 0 12px;">
        <strong>Usuario:</strong> {{ $user->email }}
    </p>

    <p style="margin: 0;">
        El enlace sirve durante {{ $days }} días.
        @if($advisor?->validName())
            Si tienes dudas, escríbele a tu asesor {{ $advisor->validName() }}@if($advisor->validEmail()): <a href="mailto:{{ $advisor->validEmail() }}" style="color: #0f766e;">{{ $advisor->validEmail() }}</a>@endif.
        @endif
    </p>
@endsection

@section('cta')
    <a href="{{ $acceptUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 18px; background-color: #36b1bb; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; border-radius: 8px;">
        Crear mi contraseña
    </a>
@endsection
