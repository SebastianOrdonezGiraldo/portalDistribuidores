{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\CommerceSettingsAdminController::edit.
- Expects: $current (CommercePricingRules), $history (rule, rules, changes, restores) and $activeCompanies (silver, gold).
- Owns: minimum orders, Gold price threshold and their history. Advisors and Gold texts have their own tab.
- Notes: resources/js/admin/commerce-rules.js writes what is about to change into the confirmation.
--}}
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header
            title="Reglas comerciales"
            subtitle="Cuánto debe sumar un pedido para comprar y para tener precios Oro. Los precios se cambian en cada producto."
        />
    </x-slot>

    @php
        $basis = old('gold_pricing_threshold_basis', $current->goldPricingThresholdBasis->value);
        $bases = \App\Modules\Shared\Enums\GoldThresholdBasis::cases();
        $companies = fn (string $tier, string $label) => $activeCompanies[$tier] === 1
            ? "Aplica a 1 empresa {$label} activa."
            : 'Aplica a '.number_format($activeCompanies[$tier], 0, ',', '.')." empresas {$label} activas.";
        $latest = $history->first()['rule'] ?? null;
    @endphp

    <x-admin.settings.tabs />

    <div class="commerce-settings">
        <x-ui.card class="p-5">
            <form
                action="{{ route('admin.settings.commerce.update') }}"
                method="POST"
                data-loading-form
                data-commerce-rules
                data-confirm="¿Guardar las reglas comerciales?"
            >
                @csrf
                @method('PATCH')

                <x-admin.settings.commerce-rule
                    name="silver_min_order"
                    title="Pedido mínimo Plata"
                    toggle="Exigir un mínimo"
                    :enabled="(bool) old('silver_min_order_enabled', $current->silverMinOrderEnabled)"
                    :amount="old('silver_min_order_amount', $current->silverMinOrderAmount)"
                    :saved-enabled="$current->silverMinOrderEnabled"
                    :saved-amount="$current->silverMinOrderAmount"
                    sentence-on="Un cliente Plata necesita :monto para hacer un pedido."
                    sentence-off="Un cliente Plata puede pedir cualquier monto."
                    value-off="sin mínimo"
                    :scope="$companies('silver', 'Plata')"
                />

                <x-admin.settings.commerce-rule
                    name="gold_min_order"
                    title="Pedido mínimo Oro"
                    toggle="Exigir un mínimo"
                    :enabled="(bool) old('gold_min_order_enabled', $current->goldMinOrderEnabled)"
                    :amount="old('gold_min_order_amount', $current->goldMinOrderAmount)"
                    :saved-enabled="$current->goldMinOrderEnabled"
                    :saved-amount="$current->goldMinOrderAmount"
                    sentence-on="Un cliente Oro necesita :monto para hacer un pedido."
                    sentence-off="Un cliente Oro puede pedir cualquier monto."
                    value-off="sin mínimo"
                    :scope="$companies('gold', 'Oro')"
                />

                <x-admin.settings.commerce-rule
                    name="gold_pricing_threshold"
                    title="Precios Oro"
                    toggle="Exigir un monto"
                    :enabled="(bool) old('gold_pricing_threshold_enabled', $current->goldPricingThresholdEnabled)"
                    :amount="old('gold_pricing_threshold_amount', $current->goldPricingThresholdAmount)"
                    :saved-enabled="$current->goldPricingThresholdEnabled"
                    :saved-amount="$current->goldPricingThresholdAmount"
                    sentence-on="Un cliente Oro tiene precios Oro desde :monto. Por debajo, paga precios Plata."
                    sentence-off="Un cliente Oro siempre tiene precios Oro."
                    value-on="desde :monto"
                    value-off="siempre"
                    :scope="$companies('gold', 'Oro')"
                >
                    <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1">
                        <label class="text-sm text-slate-700" for="gold_pricing_threshold_basis">Para llegar a ese monto, el pedido se suma</label>
                        <x-ui.select id="gold_pricing_threshold_basis" name="gold_pricing_threshold_basis" class="!w-auto !pr-9" data-rule-basis data-saved="{{ $current->goldPricingThresholdBasis->value }}">
                            @foreach($bases as $option)
                                <option value="{{ $option->value }}" @selected($basis === $option->value)>{{ lcfirst($option->label()) }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <x-input-error :messages="$errors->get('gold_pricing_threshold_basis')" />
                </x-admin.settings.commerce-rule>

                <div class="flex flex-col gap-3 border-t border-slate-200 pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-xs text-slate-500">Los montos incluyen IVA. Los pedidos ya hechos no cambian.</p>
                    <x-ui.button type="submit" variant="primary" class="justify-center" data-commerce-save data-loading-label="Guardando…">Guardar cambios</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card class="p-5">
            <h2 class="card-title">Historial</h2>

            @if($history->isEmpty())
                <p class="mt-3 text-sm text-slate-500">Todavía no hay cambios guardados.</p>
            @endif

            <ol class="mt-1 divide-y divide-slate-100">
                @foreach($history as $entry)
                    @php
                        $rule = $entry['rule'];
                        $date = $rule->created_at?->format('d/m/Y H:i');
                    @endphp
                    <li class="flex items-start justify-between gap-3 py-3 text-sm" data-commerce-version>
                        <div class="min-w-0">
                            <p class="text-xs text-slate-500">{{ $date }} · {{ $rule->createdBy->name ?? 'Sistema' }}</p>
                            @if($entry['changes'] === null)
                                <p class="mt-0.5 text-slate-700">Primera configuración</p>
                            @elseif($entry['changes'] === [])
                                <p class="mt-0.5 text-slate-500">Sin cambios para los clientes</p>
                            @endif
                            @foreach($entry['changes'] ?? [] as $change)
                                <p class="mt-0.5 text-slate-700">{{ $change['label'] }}: <span class="text-slate-500">{{ $change['from'] }} →</span> <strong class="font-semibold text-slate-900">{{ $change['to'] }}</strong></p>
                            @endforeach
                        </div>

                        @if($rule->is($latest))
                            <x-ui.badge variant="success" class="flex-none">Vigente</x-ui.badge>
                        @elseif($entry['restores'] !== [])
                            <form
                                action="{{ route('admin.settings.commerce.update') }}"
                                method="POST"
                                class="flex-none"
                                data-loading-form
                                data-confirm="{{ "Volver a las reglas del {$date}:\n".collect($entry['restores'])->map(fn ($change) => "{$change['label']}: {$change['from']} → {$change['to']}")->implode("\n") }}"
                            >
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="silver_min_order_enabled" value="{{ (int) $entry['rules']->silverMinOrderEnabled }}">
                                <input type="hidden" name="silver_min_order_amount" value="{{ $entry['rules']->silverMinOrderAmount }}">
                                <input type="hidden" name="gold_min_order_enabled" value="{{ (int) $entry['rules']->goldMinOrderEnabled }}">
                                <input type="hidden" name="gold_min_order_amount" value="{{ $entry['rules']->goldMinOrderAmount }}">
                                <input type="hidden" name="gold_pricing_threshold_enabled" value="{{ (int) $entry['rules']->goldPricingThresholdEnabled }}">
                                <input type="hidden" name="gold_pricing_threshold_amount" value="{{ $entry['rules']->goldPricingThresholdAmount }}">
                                <input type="hidden" name="gold_pricing_threshold_basis" value="{{ $entry['rules']->goldPricingThresholdBasis->value }}">
                                <button type="submit" class="btn btn-secondary !px-3 !py-1.5 text-xs" data-loading-label="Guardando…">Volver a usar</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ol>
        </x-ui.card>
    </div>
</x-app-layout>
