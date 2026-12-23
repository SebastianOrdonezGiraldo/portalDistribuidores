@extends('emails.layouts.base')

@section('title', $heading)
@section('preheader', $messageText)
@section('heading', $heading)

@section('content')
    <p style="margin: 0 0 12px;">{{ $messageText }}</p>

    @if($missingReceipt)
        <p style="margin: 0 0 12px; padding: 10px 12px; background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; color: #7f1d1d;">
            No pudimos adjuntar el archivo del comprobante. Ábrelo desde el pedido; si tampoco se ve, pídeselo de nuevo al cliente.
        </p>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 14px 0 18px; border: 1px solid #e2e8f0; border-radius: 10px;">
        @foreach($rows as $label => $value)
            <tr>
                <td style="padding: 10px 14px; {{ $loop->last ? '' : 'border-bottom: 1px solid #e2e8f0;' }} font-size: 13px; color: #475569;">{{ $label }}</td>
                <td style="padding: 10px 14px; {{ $loop->last ? '' : 'border-bottom: 1px solid #e2e8f0;' }} font-size: 13px; color: #0f172a;" align="right">
                    @if($label === 'Valor')
                        <strong style="font-size: 16px;">{{ $value }}</strong>
                    @else
                        {{ $value }}
                    @endif
                </td>
            </tr>
        @endforeach
    </table>
@endsection

@section('cta')
    <a href="{{ $orderUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 18px; background-color: #36b1bb; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; border-radius: 8px;">
        {{ $ctaLabel }}
    </a>
@endsection
