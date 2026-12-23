@props(['messages' => []])

{{--
Component contract:
- Props: messages with the errors of the code.
- Use for: 4 digit email codes. The form needs x-data="verificationCode" and the @paste handler; it submits itself.
--}}
<fieldset>
    <legend class="sr-only">Código de 4 dígitos</legend>
    <div class="flex justify-center gap-3" x-ref="digits">
        @for ($i = 0; $i < 4; $i++)
            <input
                type="text"
                inputmode="numeric"
                aria-label="Dígito {{ $i + 1 }}"
                @input="fill({{ $i }}, $event.target.value)"
                @keydown="move($event, {{ $i }})"
                @focus="$event.target.select()"
                @if($i === 0) autofocus autocomplete="one-time-code" @else autocomplete="off" @endif
                @if($messages) aria-invalid="true" aria-describedby="code-error" @endif
                class="h-16 w-14 rounded-xl border border-slate-300 bg-slate-50 text-center text-2xl font-bold text-slate-900 shadow-sm transition focus:border-brand-primary focus:bg-white focus:outline-none focus:ring-4 focus:ring-brand-primary/15"
            />
        @endfor
    </div>
    <input type="hidden" name="code" x-ref="code">
    <x-input-error id="code-error" role="alert" :messages="$messages" class="mt-3 text-center" />
</fieldset>
