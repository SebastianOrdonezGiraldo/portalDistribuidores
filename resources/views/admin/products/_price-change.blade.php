{{--
Partial of admin/products/form: one line of the price history.
- Expects: $change (ProductPriceChange).
--}}
<li class="py-2 text-sm">
    @foreach([['Oro', $change->previous_price, $change->new_price], ['Plata', $change->previous_silver_price, $change->new_silver_price]] as [$tier, $from, $to])
        @continue($from !== null && (float) $from === (float) $to)
        <p>
            <span class="text-slate-500">{{ $tier }}{{ filled($change->variant_label) ? ' ('.$change->variant_label.')' : '' }}:</span>
            @if($from !== null)
                <span class="tabular-nums text-slate-500 line-through">${{ number_format((float) $from, 0, ',', '.') }}</span>
                <span aria-hidden="true">→</span><span class="sr-only">pasa a</span>
            @endif
            <span class="font-semibold tabular-nums text-slate-900">${{ number_format((float) $to, 0, ',', '.') }}</span>
        </p>
    @endforeach
    <p class="text-xs text-slate-500">{{ $change->user_name ?? 'Sistema' }} · {{ $change->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }} · {{ $change->source->label() }}</p>
</li>
