@extends('emails.layouts.base')

@section('title', 'Producto disponible | Portal Distribuidores')
@section('preheader', $itemName.' ya llegó.')
@section('heading', 'El producto que te interesó ya llegó')

@section('content')
    <p style="margin: 0 0 12px;">Hola {{ $clientName }},</p>

    <p style="margin: 0 0 16px;">El producto que te interesó y estaba agotado ya llegó:</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 14px 0 18px; border: 1px solid #bae6eb; border-radius: 10px; background-color: #f0fdff;">
        <tr>
            <td style="padding: 14px 16px; font-size: 14px;">
                <p style="margin: 0 0 4px; color: #0f172a;"><strong>{{ $itemName }}</strong></p>
                <p style="margin: 0; color: #475569;">SKU {{ $sku }}</p>
            </td>
        </tr>
    </table>

    <p style="margin: 0 0 12px;">Las unidades no quedan reservadas hasta que confirmes el pedido.</p>

    <p style="margin: 0; color: #64748b; font-size: 13px;">
        Recibes este correo porque activaste el aviso de disponibilidad en el Portal de Distribuidores. Es un aviso único.
    </p>
@endsection

@section('cta')
    <a href="{{ $productUrl }}" target="_blank" rel="noopener noreferrer" style="display: inline-block; padding: 12px 18px; background-color: #36b1bb; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; border-radius: 8px;">
        Ver producto
    </a>
@endsection
