Recibimos tu solicitud de cotización {{ $order->oc_number }}.

Hola {{ $order->contact_name }},

Tu solicitud fue registrada correctamente y está en revisión comercial.

Resumen:
- Número: {{ $order->oc_number }}
- Empresa: {{ $order->company_name }}
- Correo: {{ $order->contact_email ?? '-' }}
- Total estimado: ${{ number_format((float) $order->total_amount, 2, ',', '.') }}

Adjuntamos el PDF con el detalle de la cotización.
Este correo confirma recepción, no confirma compra.

Portal: {{ $portalUrl }}

Import Corporal Medical SAS
