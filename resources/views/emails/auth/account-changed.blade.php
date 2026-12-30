@extends('emails.layouts.base')

@section('title', $title.' | Portal Distribuidores')
@section('preheader', 'Si fuiste tú, no tienes que hacer nada.')
@section('heading', $title)

@section('content')
    <p style="margin: 0 0 12px;">
        Hola {{ $recipientName }},
    </p>

    <p style="margin: 0 0 12px;">
        @if($emailChanged)
            El {{ $when }} se cambió el correo con el que entras al Portal de Distribuidores. Este correo ya no sirve para entrar.
        @else
            El {{ $when }} se cambió tu contraseña del Portal de Distribuidores. La cuenta se cerró en los demás equipos.
        @endif
    </p>

    <p style="margin: 0 0 12px;">
        <strong>Si fuiste tú,</strong> no tienes que hacer nada.
    </p>

    <p style="margin: 0;">
        @if($emailChanged)
            <strong>Si no fuiste tú,</strong> escríbenos ya para recuperar tu cuenta.
        @else
            <strong>Si no fuiste tú,</strong> cambia la contraseña ahora: así sacas del portal a quien haya entrado.
        @endif
    </p>
@endsection

@if(! $emailChanged || $supportUrl)
    @section('cta')
        <a href="{{ $emailChanged ? $supportUrl : $resetUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 18px; background-color: #36b1bb; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; border-radius: 8px;">
            {{ $emailChanged ? 'No fui yo, escribir por WhatsApp' : 'No fui yo, cambiar la contraseña' }}
        </a>
    @endsection
@endif
