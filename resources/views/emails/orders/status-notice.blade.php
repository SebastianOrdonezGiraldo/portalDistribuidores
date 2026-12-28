{{-- Dispatch, tracking number and cancellation notices to the customer. Data: OrderStatusCustomerMail. --}}
@extends('emails.layouts.base')

@section('title', $heading)
@section('preheader', $messageText)
@section('heading', $heading)

@section('content')
    <p style="margin: 0 0 12px;">Hola {{ $order->contact_name }},</p>
    <p style="margin: 0 0 12px;">{{ $messageText }}</p>

    @if($rows !== [])
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 14px 0 18px; border: 1px solid #e2e8f0; border-radius: 10px;">
            @foreach($rows as $label => $value)
                <tr>
                    <td style="padding: 10px 14px; {{ $loop->last ? '' : 'border-bottom: 1px solid #e2e8f0;' }} font-size: 13px; color: #475569;">{{ $label }}</td>
                    <td style="padding: 10px 14px; {{ $loop->last ? '' : 'border-bottom: 1px solid #e2e8f0;' }} font-size: 13px; color: #0f172a;" align="right">
                        <strong @if($label === 'Número de guía') style="font-size: 16px;" @endif>{{ $value }}</strong>
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    @if($paymentHint)
        <p style="margin: 0 0 12px; padding: 10px 12px; background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; color: #78350f;">
            Nos enviaste un comprobante de pago. Escríbele a tu asesor para acordar qué hacer con ese dinero.
        </p>
    @endif

    @if($advisorName || $advisorEmail || $advisorWhatsappUrl)
        <p style="margin: 0;">
            ¿Dudas? Tu asesor{{ $advisorName ? ' es '.$advisorName : '' }}:
            @if($advisorWhatsappUrl)<a href="{{ $advisorWhatsappUrl }}" style="color: #0f766e;">escribir por WhatsApp</a>@endif{{ $advisorWhatsappUrl && $advisorEmail ? ' o al correo ' : '' }}@if($advisorEmail)<a href="mailto:{{ $advisorEmail }}" style="color: #0f766e;">{{ $advisorEmail }}</a>@endif
        </p>
    @endif
@endsection

@if($orderUrl)
    @section('cta')
        <a href="{{ $orderUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 18px; background-color: #36b1bb; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; border-radius: 8px;">
            Ver mi pedido
        </a>
    @endsection
@endif
