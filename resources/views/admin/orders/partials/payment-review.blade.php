{{--
Payment block of the admin order page: receipt next to the expected amount, and the decision.
Expects: $order with paymentReviews loaded, $receiptAvailable (the file is really in storage).
--}}
@php
    $hasReceipt = filled($order->payment_receipt_path);
    $showsReceipt = $hasReceipt && $receiptAvailable;
    $previewType = $hasReceipt ? $order->paymentReceiptPreviewType() : null;
    $receiptUrl = route('admin.orders.payment.receipt', $order);
    $previewUrl = $receiptUrl.'?inline=1';
    $amount = '$'.number_format((float) $order->total_amount, 0, ',', '.');
@endphp
<x-ui.card id="pago" class="scroll-mt-24 {{ $order->hasPaymentToReview() ? 'ring-2 ring-amber-300' : '' }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="card-title">{{ $order->hasPaymentToReview() ? 'Revisa el pago' : 'Pago' }}</h2>
        <span class="badge {{ $order->payment_status->badgeClass() }}">{{ $order->payment_status->label() }}</span>
    </div>

    <div class="mt-4 grid gap-5 {{ $showsReceipt ? 'md:grid-cols-2 md:grid-rows-[auto_1fr]' : '' }}">
        @if($showsReceipt)
            <div class="order-2 min-w-0 md:order-1 md:row-span-2">
                @if($previewType === 'application/pdf')
                    <iframe src="{{ $previewUrl }}" title="Comprobante de {{ $order->oc_number }}" class="h-96 w-full rounded-xl border border-slate-200 bg-slate-50"></iframe>
                @elseif($previewType !== null)
                    <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="focus-ring block rounded-xl border border-slate-200 bg-slate-50 p-2" title="Ver en grande">
                        <img src="{{ $previewUrl }}" alt="Comprobante de {{ $order->oc_number }}" class="mx-auto max-h-96 w-auto max-w-full object-contain">
                    </a>
                @endif
                <div class="mt-2 flex flex-wrap gap-4 text-sm">
                    @if($previewType !== null)
                        <a href="{{ $previewUrl }}" target="_blank" rel="noopener" class="focus-ring rounded font-medium text-brand-dark hover:underline">Ver en grande</a>
                    @endif
                    <a href="{{ $receiptUrl }}" class="focus-ring rounded font-medium text-brand-dark hover:underline">Descargar</a>
                </div>
            </div>
        @endif

        <div class="order-1 min-w-0 md:order-2">
            <p class="text-sm text-slate-600">{{ $order->hasPaymentToReview() ? 'El comprobante debe decir' : ($order->payment_status === \App\Modules\Shared\Enums\PaymentStatus::Validated ? 'Valor pagado' : 'Valor a pagar') }}</p>
            <p class="text-3xl font-semibold tabular-nums text-slate-900">{{ $amount }}</p>

            <dl class="mt-3 space-y-1 text-sm text-slate-700">
                <div class="flex gap-2"><dt class="text-slate-500">Medio:</dt><dd class="font-medium">{{ $order->payment_method?->label() ?? '-' }}</dd></div>
                @if($hasReceipt && $order->payment_receipt_uploaded_at)
                    <div class="flex gap-2">
                        <dt class="text-slate-500">Recibido:</dt>
                        <dd class="font-medium">{{ $order->payment_receipt_uploaded_at->format('d/m/Y H:i') }} ({{ $order->payment_receipt_uploaded_at->diffForHumans() }})</dd>
                    </div>
                @endif
                @if($order->awaitsPaymentReceipt() && ($deadline = \App\Modules\Orders\Support\PaymentDeadline::label($order)))
                    <div class="flex gap-2"><dt class="text-slate-500">Plazo del cliente:</dt><dd class="font-medium">hasta {{ $deadline }}</dd></div>
                @endif
            </dl>

            @if($hasReceipt && ! $receiptAvailable)
                <p class="mt-3 rounded-lg border p-3 text-sm {{ $order->hasPaymentToReview() ? 'border-red-200 bg-red-50 text-red-900' : 'border-slate-200 bg-slate-50 text-slate-700' }}">No se pudo abrir el archivo del comprobante. Recarga la página{{ $order->hasPaymentToReview() ? '; si sigue igual, pídeselo de nuevo al cliente con “Rechazar comprobante”' : '. El pago ya se revisó, así que el pedido puede seguir' }}.</p>
            @endif

            @if($order->paymentRejectionReason())
                <p class="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-900"><strong>Motivo del rechazo:</strong> {{ $order->paymentRejectionReason() }}</p>
            @endif

        </div>

            @if($order->hasPaymentToReview())
                <div class="order-3 min-w-0 space-y-3">
                    <form method="POST" action="{{ route('admin.orders.payment.validate', $order) }}" data-confirm="¿Confirmas que llegaron {{ $amount }} de {{ $order->company_name }}? Le avisaremos al cliente por correo.">
                        @csrf
                        <button type="submit" class="btn btn-primary w-full justify-center">Validar pago</button>
                    </form>
                    <details @if($errors->has('note')) open @endif>
                        <summary class="btn btn-secondary w-full cursor-pointer justify-center">Rechazar comprobante</summary>
                        <form method="POST" action="{{ route('admin.orders.payment.reject', $order) }}" class="mt-3 space-y-2" data-loading-form>
                            @csrf
                            <label class="form-label" for="reject-note">Motivo (el cliente lo recibirá por correo)</label>
                            <x-ui.textarea id="reject-note" name="note" rows="2" maxlength="500" required placeholder="Ejemplo: el valor no coincide con el total">{{ old('note') }}</x-ui.textarea>
                            <x-input-error :messages="$errors->get('note')" />
                            <button type="submit" class="btn btn-danger w-full justify-center">Enviar rechazo</button>
                        </form>
                    </details>
                </div>
            @endif
    </div>
</x-ui.card>
