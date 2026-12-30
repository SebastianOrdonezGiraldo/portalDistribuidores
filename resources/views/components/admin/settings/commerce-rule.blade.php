@props([
    'name',
    'title',
    'toggle',
    'enabled',
    'amount',
    'savedEnabled',
    'savedAmount',
    'sentenceOn',
    'sentenceOff',
    'valueOn' => ':monto',
    'valueOff',
    'scope',
])

{{--
Component contract:
- Props: field prefix ($name), title and $toggle (checkbox text); value in the form and value saved;
  $sentenceOn / $valueOn use ":monto"; $scope says which companies it reaches.
- Slots: extra fields, shown while the rule is on.
- Use for: one commercial rule; resources/js/admin/commerce-rules.js keeps the sentence and the confirmation up to date.
--}}
@php
    $money = fn ($value) => \App\Modules\Shared\Support\NumberInput::parse($value) === null
        ? (string) $value
        : number_format((float) \App\Modules\Shared\Support\NumberInput::parse($value), 0, ',', '.');
@endphp

<fieldset
    class="commerce-rule"
    data-commerce-rule="{{ $title }}"
    data-saved-enabled="{{ $savedEnabled ? 1 : 0 }}"
    data-saved-amount="{{ $savedAmount }}"
    data-sentence-on="{{ $sentenceOn }}"
    data-sentence-off="{{ $sentenceOff }}"
    data-value-on="{{ $valueOn }}"
    data-value-off="{{ $valueOff }}"
    data-scope="{{ $scope }}"
>
    <legend class="card-title float-left">{{ $title }}</legend>

    <div class="commerce-rule__fields">
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="{{ $name }}_enabled" value="1" class="form-checkbox" data-rule-enabled @checked($enabled)>
            {{ $toggle }}
        </label>
        <div class="relative w-44 max-w-full" data-rule-on @if(! $enabled) hidden @endif>
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm text-slate-500" aria-hidden="true">$</span>
            <x-ui.input
                id="{{ $name }}_amount"
                name="{{ $name }}_amount"
                inputmode="numeric"
                autocomplete="off"
                maxlength="15"
                class="!pl-7 tabular-nums"
                :value="$money($amount)"
                aria-label="{{ $title }}: monto"
                aria-describedby="{{ $name }}_sentence"
                data-rule-amount
                required
            />
        </div>
    </div>

    <p id="{{ $name }}_sentence" class="mt-2 text-sm text-slate-600" data-rule-sentence>{{ $enabled ? str_replace(':monto', '$'.$money($amount), $sentenceOn) : $sentenceOff }}</p>
    <x-input-error :messages="$errors->get($name.'_amount')" />

    @if($slot->isNotEmpty())
        <div data-rule-on @if(! $enabled) hidden @endif>{{ $slot }}</div>
    @endif
</fieldset>
