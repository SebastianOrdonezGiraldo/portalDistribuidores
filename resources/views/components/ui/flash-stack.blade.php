{{--
Component contract:
- Props: none.
- Slots: none.
- Use for: global session status/warning/error and validation messages inside layouts.
--}}
@php
    $messages = [];
    $statusText = (string) session('status', '');
    $isCartSuccess = str_contains(strtolower($statusText), 'agregado al carrito');

    if (session('status')) {
        $messages[] = [
            'variant' => 'success',
            'title' => 'Operacion completada',
            'text' => session('status'),
            'cart_success' => $isCartSuccess,
        ];
    }

    if (session('warning')) {
        $messages[] = ['variant' => 'warning', 'title' => 'Atencion', 'text' => session('warning')];
    }

    if (session('error')) {
        $messages[] = ['variant' => 'danger', 'title' => 'Error', 'text' => session('error')];
    }

    if ($errors->any()) {
        foreach ($errors->all() as $error) {
            $messages[] = ['variant' => 'danger', 'title' => 'Validacion', 'text' => $error];
        }
    }
@endphp

@if(count($messages) > 0)
    <div class="pointer-events-none fixed inset-x-3 bottom-3 z-[100] w-auto space-y-2 sm:inset-x-auto sm:right-4 sm:bottom-4 sm:w-[min(92vw,28rem)]">
        @foreach($messages as $message)
            @if(!empty($message['cart_success']))
                <div
                    hidden
                    data-cart-flash
                    data-cart-message="{{ $message['text'] }}"
                ></div>
                @continue
            @endif

            <x-ui.alert
                :variant="$message['variant']"
                data-toast
                data-toast-timeout="5000"
                class="pointer-events-auto animate-toast-in"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-2.5">
                        @if($message['variant'] === 'success')
                            <x-ui.icon name="success" class="mt-0.5 h-5 w-5 flex-shrink-0 text-emerald-600" />
                        @elseif($message['variant'] === 'danger')
                            <x-ui.icon name="error" class="mt-0.5 h-5 w-5 flex-shrink-0 text-red-500" />
                        @elseif($message['variant'] === 'warning')
                            <x-ui.icon name="warning" class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600" />
                        @endif
                        <div>
                            <p class="font-semibold">{{ $message['title'] }}</p>
                            <p class="mt-0.5 text-sm opacity-90">{{ $message['text'] }}</p>
                        </div>
                    </div>
                    <button type="button" data-toast-dismiss class="inline-flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-lg opacity-60 transition hover:opacity-100" aria-label="Cerrar">
                        <x-ui.icon name="close" class="h-3.5 w-3.5" />
                    </button>
                </div>
            </x-ui.alert>
        @endforeach
    </div>
@endif
