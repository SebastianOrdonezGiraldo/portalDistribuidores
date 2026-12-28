@props(['id' => 'password', 'name' => 'password', 'rules' => false])

{{--
Component contract:
- Props: id, name; rules shows what a new password needs, ticked off while typing.
- Use for: every password field. The eye replaces a "confirm password" field.
- Notes: the rules mirror App\Providers\SecurityServiceProvider::configurePasswordDefaults().
--}}
@php
    $requirements = [
        '8 caracteres' => '.{8,}',
        'Una mayúscula' => '\p{Lu}',
        'Una minúscula' => '\p{Ll}',
        'Un número' => '\p{N}',
        'Un símbolo, como * o #' => '[\p{Z}\p{S}\p{P}]',
    ];
@endphp
<div x-data="{ visible: false, value: '', meets(rule) { return new RegExp(rule, 'u').test(this.value) } }">
    <div class="relative mt-1">
        <input
            {{ $attributes->merge(['class' => 'form-input block w-full pr-11', 'required' => true]) }}
            id="{{ $id }}"
            name="{{ $name }}"
            type="password"
            x-bind:type="visible ? 'text' : 'password'"
            x-model="value"
            autocapitalize="none"
            spellcheck="false"
            @if($rules) aria-describedby="{{ $id }}-rules" @endif
        >
        <button type="button" @click="visible = !visible" x-bind:aria-label="visible ? 'Ocultar contraseña' : 'Mostrar contraseña'" x-bind:aria-pressed="visible" class="focus-ring absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-xl text-slate-400 transition hover:text-brand-dark">
            <x-ui.icon name="eye" x-show="!visible" class="h-5 w-5" />
            <x-ui.icon name="eye-off" x-cloak x-show="visible" class="h-5 w-5" />
        </button>
    </div>
    @if($rules)
        <ul id="{{ $id }}-rules" class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
            @foreach($requirements as $label => $rule)
                <li class="inline-flex items-center gap-1.5" x-bind:class="meets(@js($rule)) && 'font-medium text-emerald-700'">
                    <span class="inline-flex h-3.5 w-3.5 items-center justify-center" aria-hidden="true">
                        <span class="h-1.5 w-1.5 rounded-full bg-slate-300" x-show="!meets(@js($rule))"></span>
                        <x-ui.icon name="check" x-cloak x-show="meets({{ Js::from($rule) }})" class="h-3.5 w-3.5" />
                    </span>
                    {{ $label }}
                </li>
            @endforeach
        </ul>
    @endif
</div>
