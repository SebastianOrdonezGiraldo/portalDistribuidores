{{--
Partial: what happens after the receipt is sent, and the message to the advisor.
Expects: $order. ReceiptAdvisorComposer adds $receiptAdvisorName and $receiptAdvisorUrl (both nullable).
Used by: orders.partials.payment-panel and orders.payment-receipt.
--}}
<h3 class="text-sm font-semibold text-slate-900">Qué sigue</h3>
<ol class="mt-2 list-decimal space-y-1.5 pl-5 text-sm leading-relaxed text-slate-700">
    <li>{{ $receiptAdvisorName ? 'Tu asesor '.$receiptAdvisorName.' revisa' : 'Nuestro equipo revisa' }} el comprobante. No tienes que pagar de nuevo.</li>
    <li>Te avisamos por correo si el pago se aprueba o si hay algo por corregir.</li>
    <li>Con el pago aprobado, seguimos con tu pedido.</li>
</ol>
@if($receiptAdvisorUrl)
    <div class="mt-4">
        <a href="{{ $receiptAdvisorUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary w-full justify-center gap-2 sm:w-auto" data-receipt-advisor>
            <x-ui.icon name="whatsapp" class="h-5 w-5" />
            {{ $receiptAdvisorName ? 'Avisarle a '.$receiptAdvisorName.' por WhatsApp' : 'Avisar por WhatsApp' }}
        </a>
        <p class="form-help">El mensaje ya va escrito con los datos del pedido. Solo tienes que enviarlo.</p>
    </div>
@endif
