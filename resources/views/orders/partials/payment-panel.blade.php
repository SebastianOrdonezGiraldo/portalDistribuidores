{{--
Partial: payment steps for a pay order (transfer, then receipt upload).
Expects: $order, optional $paymentUploadUrl (magic link to upload from another device).
Used by: orders.submitted, orders.show and empresa.orders.show.
Notes: status-poll.js updates the badge/message and swaps the upload zone for what happens next; payment-panel.js owns copy buttons and time left.
--}}
@php
    $paymentUploadUrl = $paymentUploadUrl ?? null;
    $allowsUpload = $order->acceptsPaymentReceipt();
    $method = $order->payment_method;
    $account = $method?->account();
    $methodImageUrl = $method?->instructionImageUrl();
    $amount = (int) round((float) $order->total_amount);
    $secondsLeft = \App\Modules\Orders\Support\PaymentDeadline::secondsLeft($order);
    $deadlineLabel = \App\Modules\Orders\Support\PaymentDeadline::label($order);
@endphp

@if($order->requiresManualPayment())
    <x-ui.card
        id="pago"
        class="relative isolate scroll-mt-24 overflow-hidden p-4 sm:p-5"
        data-payment-panel
        data-payment-status-url="{{ route('orders.payment-status', $order) }}"
        data-payment-status="{{ $order->payment_status->value }}"
        data-payment-expires-at="{{ $order->payment_reservation_expires_at?->toIso8601String() }}"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="card-title" data-payment-heading>{{ $allowsUpload ? 'Completa tu pago' : 'Pago del pedido' }}</h2>
            <span class="badge {{ $order->payment_status->badgeClass() }}" data-payment-status-badge>{{ $order->payment_status->label() }}</span>
        </div>

        <p class="mt-2 text-sm text-slate-600" data-payment-status-message>
            @if($order->isClosed())
                Este pedido está {{ mb_strtolower($order->status->label()) }}: no hagas transferencias. Si ya pagaste, escríbele a tu asesor.
            @else
            @switch($order->payment_status)
                @case(\App\Modules\Shared\Enums\PaymentStatus::PendingUpload)
                    Transfiere el valor exacto y sube el comprobante. Si no llega a tiempo, el pedido se cancela y las unidades se liberan.
                    @break
                @case(\App\Modules\Shared\Enums\PaymentStatus::Rejected)
                    Tu comprobante fue rechazado.@if($order->paymentRejectionReason()) <strong class="text-slate-900">Motivo: {{ \Illuminate\Support\Str::finish($order->paymentRejectionReason(), '.') }}</strong>@endif
                    Sube uno nuevo antes de que venza la reserva.
                    @break
                @case(\App\Modules\Shared\Enums\PaymentStatus::Confirming)
                    Comprobante recibido. Estamos confirmando tu pago.
                    @break
                @case(\App\Modules\Shared\Enums\PaymentStatus::Validated)
                    Pago validado. Continuamos con la gestión de tu pedido.
                    @break
                @case(\App\Modules\Shared\Enums\PaymentStatus::Expired)
                    El plazo de pago venció y la reserva se liberó. Puedes armar un nuevo pedido desde el catálogo.
                    @break
            @endswitch
            @endif
        </p>

        {{-- Also rendered while the receipt is missing: status-poll.js shows it when it arrives from the phone. --}}
        @if($allowsUpload || ($order->payment_status === \App\Modules\Shared\Enums\PaymentStatus::Confirming && ! $order->isClosed()))
            <div class="mt-4 border-t border-slate-200 pt-4" data-payment-receipt-sent @if($allowsUpload) hidden @endif>
                @include('orders.partials.receipt-sent')
            </div>
        @endif

        @if($allowsUpload)
            <div data-payment-upload-zone>
                @if($deadlineLabel)
                    <p class="payment-deadline" data-payment-countdown="{{ $secondsLeft }}">
                        @if($secondsLeft > 0)
                            <span>Sube el comprobante antes de <strong>{{ $deadlineLabel }}</strong></span>
                            <strong class="tabular-nums" data-payment-time-left>Quedan {{ max(1, (int) ceil($secondsLeft / 60)) }} min</strong>
                        @else
                            <span>El plazo ya venció. Si alcanzaste a pagar, sube el comprobante ahora.</span>
                        @endif
                    </p>
                @endif

                <ol class="payment-steps">
                    <li>
                        <h3 class="payment-step-title"><span aria-hidden="true">1</span> Transfiere con {{ $method->label() }}</h3>
                        @if($order->payment_status === \App\Modules\Shared\Enums\PaymentStatus::Rejected)
                            <p class="mt-2 text-sm font-semibold text-slate-900">¿Ya transferiste? No pagues de nuevo: sube otro comprobante en el paso 2.</p>
                        @endif
                        <div @class(['mt-3 grid gap-4', 'lg:grid-cols-[minmax(0,1fr)_11rem]' => $methodImageUrl])>
                            <div>
                                <dl class="payment-facts">
                                    <div>
                                        <dt>Valor a transferir</dt>
                                        <dd class="text-lg">${{ number_format($amount, 0, ',', '.') }}</dd>
                                        <button type="button" class="btn btn-secondary" data-payment-copy="{{ $amount }}" aria-label="Copiar el valor a transferir">Copiar</button>
                                    </div>
                                    @if($account)
                                        <div>
                                            <dt>{{ $account['label'] }}</dt>
                                            <dd class="text-lg">{{ $account['value'] }}</dd>
                                            <button type="button" class="btn btn-secondary" data-payment-copy="{{ $account['value'] }}" aria-label="Copiar {{ $account['label'] }}">Copiar</button>
                                        </div>
                                    @endif
                                </dl>
                                <ul class="mt-2 space-y-0.5 text-sm text-slate-600">
                                    @foreach($method->supportingLines() as $line)
                                        <li>{{ $line }}</li>
                                    @endforeach
                                </ul>
                                <p class="sr-only" role="status" data-payment-copy-status></p>
                            </div>
                            @if($methodImageUrl)
                                {{-- On a phone the QR cannot be scanned from the same screen, so it stays folded. --}}
                                <details class="lg:hidden">
                                    <summary class="payment-more">Ver el QR para pagar</summary>
                                    <img src="{{ $methodImageUrl }}" loading="lazy" alt="QR para pagar con {{ $method->label() }}" class="mx-auto mt-2 w-full max-w-64 rounded-xl">
                                </details>
                                <img src="{{ $methodImageUrl }}" loading="lazy" alt="QR para pagar con {{ $method->label() }}" class="hidden w-44 rounded-xl lg:block">
                            @endif
                        </div>
                    </li>

                    <li>
                        <h3 class="payment-step-title"><span aria-hidden="true">2</span> Sube el comprobante</h3>
                        <form
                            action="{{ route('orders.payment-receipt.upload', $order) }}"
                            method="POST"
                            enctype="multipart/form-data"
                            class="mt-3"
                            data-loading-form
                        >
                            @csrf
                            <label class="form-label" for="receipt">Imagen o PDF, máximo {{ \App\Modules\Orders\Support\PaymentReceiptUploadLimits::maxSizeLabel() }}</label>
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                <input
                                    id="receipt"
                                    name="receipt"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,image/gif,application/pdf"
                                    required
                                    class="form-input min-w-0 flex-1"
                                >
                                <x-ui.button type="submit" variant="primary" class="w-full shrink-0 justify-center sm:w-auto" data-loading-label="Subiendo...">
                                    Subir comprobante
                                </x-ui.button>
                            </div>
                            <x-input-error :messages="$errors->get('receipt')" class="mt-2" />
                        </form>

                        <details class="mt-3 hidden lg:block" @if(session('payment_upload_url')) open @endif>
                            <summary class="payment-more">¿Tienes el comprobante en el celular?</summary>
                            <div class="mt-3 flex items-center gap-4">
                                @if($paymentUploadUrl)
                                    <canvas
                                        data-qr-url="{{ $paymentUploadUrl }}"
                                        width="160"
                                        height="160"
                                        class="shrink-0 rounded-xl border border-slate-200 bg-white p-2"
                                        aria-label="Código para subir el comprobante desde el celular"
                                    ></canvas>
                                @endif
                                <div class="space-y-2 text-sm text-slate-600">
                                    <p>Escanea este código con la cámara del celular para subir la foto desde allí. No sirve para pagar.</p>
                                    <button type="submit" form="payment-upload-link-form" class="focus-ring rounded font-semibold text-brand-dark hover:underline">{{ $paymentUploadUrl ? 'El código venció, generar otro' : 'Generar código' }}</button>
                                </div>
                            </div>
                        </details>
                        <form id="payment-upload-link-form" action="{{ route('orders.payment-upload-link', $order) }}" method="POST" hidden>@csrf</form>
                    </li>
                </ol>
            </div>
        @endif
    </x-ui.card>

    <x-orders.payment-success-modal />
@endif
