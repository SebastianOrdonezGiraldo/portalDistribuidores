@extends('emails.layouts.base')

@section('title', 'Pedido '.$order->oc_number)
@section('preheader', $awaitsReceipt ? 'Transfiere '.$amount.' y sube el comprobante'.($deadline ? ' antes de '.$deadline : '').'.' : 'Registramos tu pedido.')
@section('heading', $awaitsReceipt ? 'Falta tu pago para el pedido '.$order->oc_number : 'Registramos tu pedido '.$order->oc_number)

@section('content')
    <p style="margin: 0 0 12px;">
        Hola {{ $order->contact_name }},
    </p>

    @if($awaitsReceipt)
        <p style="margin: 0 0 12px;">
            Registramos tu pedido y reservamos las unidades. Transfiere el valor exacto y sube el comprobante <strong>{{ $deadline ? 'antes de '.$deadline : 'cuanto antes' }}</strong>. Si no llega a tiempo, el pedido se cancela y las unidades se liberan.
        </p>
    @else
        <p style="margin: 0 0 12px;">
            Estado del pago: <strong>{{ $order->payment_status->label() }}</strong>.
        </p>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 14px 0 18px; border: 1px solid #e2e8f0; border-radius: 10px;">
        <tr>
            <td style="padding: 12px 14px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #475569;">Pedido</td>
            <td style="padding: 12px 14px; border-bottom: 1px solid #e2e8f0; font-size: 15px; color: #0f172a;" align="right"><strong>{{ $order->oc_number }}</strong></td>
        </tr>
        @if($awaitsReceipt)
        <tr>
            <td style="padding: 12px 14px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #475569;">Pagas con</td>
            <td style="padding: 12px 14px; border-bottom: 1px solid #e2e8f0; font-size: 15px; color: #0f172a;" align="right"><strong>{{ $order->payment_method->label() }}</strong></td>
        </tr>
            @if($account)
        <tr>
            <td style="padding: 12px 14px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #475569;">{{ $account['label'] }}</td>
            <td style="padding: 12px 14px; border-bottom: 1px solid #e2e8f0; font-size: 15px; color: #0f172a;" align="right"><strong>{{ $account['value'] }}</strong></td>
        </tr>
            @endif
        @endif
        <tr>
            <td style="padding: 12px 14px; font-size: 13px; color: #475569;">{{ $awaitsReceipt ? 'Valor a transferir' : 'Total' }}</td>
            <td style="padding: 12px 14px; font-size: 15px; color: #0f172a;" align="right"><strong>{{ $amount }}</strong></td>
        </tr>
    </table>

    @if($awaitsReceipt && $methodLines !== [])
        <p style="margin: 0 0 12px;">
            @foreach($methodLines as $line)
                {{ $line }}<br>
            @endforeach
        </p>
    @endif

    <p style="margin: 0;">
        Adjuntamos el PDF con el detalle de los productos.
    </p>
@endsection

@section('cta')
    <a href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 18px; background-color: #36b1bb; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; border-radius: 8px;">
        {{ $awaitsReceipt ? 'Subir comprobante' : 'Ver pedido' }}
    </a>
@endsection
