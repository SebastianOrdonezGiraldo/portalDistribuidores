@extends('emails.layouts.base')

@section('title', $reactivated ? 'Tu acceso está activo de nuevo | Portal Distribuidores' : 'Cuenta activada | Portal Distribuidores')
@section('preheader', $reactivated ? 'Ya puedes volver a entrar al portal.' : 'Tu cuenta fue activada y ya puedes ingresar al portal.')
@section('heading', $reactivated ? 'Tu acceso está activo de nuevo' : 'Tu cuenta ya está activa')

@section('content')
    <p style="margin: 0 0 12px;">
        Hola {{ $user->name }},
    </p>

    <p style="margin: 0 0 12px;">
        @if($reactivated)
            Reactivamos el acceso de <strong>{{ $distributor->name }}</strong>. Entra con el mismo usuario y contraseña de siempre.
        @else
            Tu cuenta asociada a <strong>{{ $distributor->name }}</strong> fue activada exitosamente.
        @endif
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 14px 0 18px; border: 1px solid #e2e8f0; border-radius: 10px;">
        <tr>
            <td style="padding: 12px 14px; font-size: 14px;">
                <p style="margin: 0 0 6px;"><strong>Usuario:</strong> {{ $user->email }}</p>
                <p style="margin: 0;"><strong>Empresa:</strong> {{ $distributor->name }}</p>
            </td>
        </tr>
    </table>

    <p style="margin: 0 0 12px;">
        Desde este momento puedes ingresar para gestionar catálogo, pedidos y documentos.
    </p>

    <p style="margin: 0;">
        Si no recuerdas tu contraseña, puedes restablecerla desde este enlace:
        <a href="{{ $resetPasswordUrl }}" target="_blank" rel="noopener noreferrer" style="color: #0f766e;">Restablecer contraseña</a>.
    </p>
@endsection

@section('cta')
    <a href="{{ $loginUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 18px; background-color: #36b1bb; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; border-radius: 8px;">
        Ingresar al portal
    </a>
@endsection
