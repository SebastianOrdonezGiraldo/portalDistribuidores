{{--
Component contract:
- Props: open, to show the box unfolded (empty cart).
- Adds a typed or pasted list to the cart (cart.sku-list). Lines that could not be added stay written here with their reason.
- Render outside any form: it carries its own.
--}}
@props(['open' => false])

@php
    $rejected = session('sku_rejected', []);
    $text = old('sku_list', implode("\n", array_column($rejected, 'text')));
    $error = $errors->first('sku_list');
@endphp

<details {{ $attributes->class('sku-entry') }} @if($open || $rejected !== [] || $error) open @endif>
    <summary>
        <x-ui.icon name="lightning" class="h-5 w-5 text-brand-dark" />
        Agregar por SKU
        <x-ui.icon name="chevron-down" class="sku-entry-chevron h-4 w-4" />
    </summary>

    <form action="{{ route('cart.sku-list') }}" method="POST" class="sku-entry-body" data-loading-form data-sku-entry>
        @csrf
        @if($rejected !== [])
            <div class="sku-entry-rejected" role="alert">
                <p class="font-semibold">{{ count($rejected) === 1 ? 'Esta línea no se agregó' : 'Estas '.count($rejected).' líneas no se agregaron' }}. Corrígela{{ count($rejected) === 1 ? '' : 's' }} abajo y vuelve a enviar.</p>
                <ul>
                    @foreach($rejected as $line)
                        <li>
                            <strong>{{ $line['text'] }}</strong>
                            <span>{{ $line['reason'] }} @if($line['url'])<a href="{{ $line['url'] }}" class="font-semibold underline">Ver producto</a>@endif</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <label for="sku-list" class="block text-sm text-slate-600">
            Un producto por línea: SKU y cantidad. También puedes pegar las dos columnas desde Excel.
        </label>
        <textarea
            id="sku-list"
            name="sku_list"
            rows="{{ min(10, max(4, substr_count($text, "\n") + 1)) }}"
            class="form-textarea"
            placeholder="EL-06  10&#10;EL-05  50"
            autocapitalize="characters"
            autocomplete="off"
            spellcheck="false"
            required
            @if($error) aria-invalid="true" aria-describedby="sku-list-error" @endif
        >{{ $text }}</textarea>
        @if($error)<p id="sku-list-error" class="form-error !mt-0">{{ $error }}</p>@endif
        <button type="submit" class="btn btn-secondary justify-self-start max-sm:w-full" data-loading-label="Agregando...">Agregar al carrito</button>
    </form>
</details>
