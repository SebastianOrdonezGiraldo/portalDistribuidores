@extends('emails.layouts.base')

@section('title', 'Sobre tu solicitud de acceso | Portal Distribuidores')
@section('preheader', 'Por ahora no pudimos aprobar el acceso de tu empresa.')
@section('heading', 'No pudimos aprobar tu solicitud')

@section('content')
    <p style="margin: 0 0 12px;">
        Hola {{ $user->name }},
    </p>

    <p style="margin: 0 0 12px;">
        Revisamos la solicitud de <strong>{{ $distributor->name }}</strong> y por ahora no pudimos aprobar su acceso al portal.
    </p>

    @if($distributor->rejection_reason)
        <p style="margin: 0 0 12px; padding: 12px 14px; border: 1px solid #e2e8f0; border-radius: 10px;">
            <strong>Motivo:</strong> {{ $distributor->rejection_reason }}
        </p>
    @endif

    <p style="margin: 0;">
        Si crees que es un error o ya tienes lo que falta, escríbenos a
        <a href="mailto:{{ $contactEmail }}" style="color: #0f766e;">{{ $contactEmail }}</a> y lo revisamos de nuevo.
    </p>
@endsection
