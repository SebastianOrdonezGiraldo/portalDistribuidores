@props([
    'tier',
    'metrics',
])

{{--
Component contract:
- Props: DistributorTier $tier, DistributorTierMetrics $metrics.
- Slots: none.
- Use for: catalog (or other) KPI strip; labels/hints come from presentation config.
- Notes: benefits count is PLACEHOLDER from config until a promotions module exists.
--}}
@php
    /** @var \App\Modules\Shared\Enums\DistributorTier $tier */
    /** @var \App\Modules\Orders\Pricing\DistributorTierMetrics $metrics */
    $kpis = $tier->kpis();
    $money = static fn (string $decimal): string => '$'.number_format((float) $decimal, 0, ',', '.');
    $formatTrend = static function (?float $percent): ?string {
        if ($percent === null) {
            return null;
        }

        $prefix = $percent >= 0 ? '+' : '';

        return $prefix.rtrim(rtrim(number_format($percent, 1, '.', ''), '0'), '.').'% vs. mes anterior';
    };

    $savingsCfg = $kpis['savings'] ?? [];
    $discountCfg = $kpis['discount'] ?? [];
    $ordersCfg = $kpis['orders'] ?? [];
    $benefitsCfg = $kpis['benefits'] ?? [];

    $savingsValue = $metrics->savingsCents > 0
        ? $money($metrics->savingsDecimal())
            .(isset($savingsCfg['value_suffix']) ? ' '.$savingsCfg['value_suffix'] : '')
        : '—';
    $savingsHint = $metrics->savingsCents > 0
        ? null
        : ($savingsCfg['empty_hint'] ?? null);

    $discountValue = str_replace(
        ':percent',
        (string) $metrics->discountPercent,
        (string) ($discountCfg['value_template'] ?? ':percent%')
    );

    $ordersSuffix = $metrics->ordersCount === 1
        ? ($ordersCfg['value_suffix_one'] ?? 'pedido este mes')
        : ($ordersCfg['value_suffix'] ?? 'pedidos este mes');
    $ordersValue = $metrics->ordersCount > 0
        ? number_format($metrics->ordersCount).' '.$ordersSuffix
        : ($ordersCfg['empty_hint'] ?? 'Aún no tienes pedidos este mes');

    $benefitsValue = number_format($metrics->benefitsCount).' '.($benefitsCfg['value_suffix'] ?? 'beneficios');
    $benefitsCta = $benefitsCfg['cta_label'] ?? null;
    $discountLocked = (bool) ($discountCfg['locked'] ?? false);
    $openBenefitsModal = $tier->hasBenefitsModal();
@endphp

<div class="tier-metrics-grid" aria-label="Indicadores de tu nivel">
    <x-ui.kpi-card
        :label="$savingsCfg['label'] ?? 'Ahorro'"
        :value="$savingsValue"
        :trend="$formatTrend($metrics->savingsTrendPercent())"
        :hint="$savingsHint"
        accent="success"
        :compact="true"
    >
        <x-slot:icon>
            <x-ui.icon name="money" class="h-5 w-5" />
        </x-slot:icon>
    </x-ui.kpi-card>

    <x-ui.kpi-card
        :label="$discountCfg['label'] ?? 'Descuento'"
        :value="$discountValue"
        :hint="$discountCfg['hint'] ?? null"
        :accent="$discountLocked ? 'warning' : 'brand'"
        :compact="true"
    >
        <x-slot:icon>
            @if($discountLocked)
                <x-ui.icon name="lock" class="h-5 w-5" />
            @else
                <x-ui.icon name="percent" class="h-5 w-5" />
            @endif
        </x-slot:icon>
    </x-ui.kpi-card>

    <x-ui.kpi-card
        :label="$ordersCfg['label'] ?? 'Pedidos'"
        :value="$ordersValue"
        :trend="$formatTrend($metrics->ordersTrendPercent())"
        accent="info"
        :compact="true"
        :href="route('empresa.orders.index')"
    >
        <x-slot:icon>
            <x-ui.icon name="order" class="h-5 w-5" />
        </x-slot:icon>
    </x-ui.kpi-card>

    @if($openBenefitsModal)
        <button
            type="button"
            class="card overflow-hidden p-4 text-left transition hover:-translate-y-0.5 hover:shadow-soft"
            @click="$dispatch('open-modal', 'tier-upgrade')"
        >
            <div class="flex items-start justify-between gap-2">
                <div class="inline-flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-xl bg-amber-50 text-amber-700">
                    <x-ui.icon name="gift" class="h-5 w-5" />
                </div>
            </div>
            <p class="mt-3 text-xs font-semibold text-amber-800/80">{{ $benefitsCfg['label'] ?? 'Beneficios de tu nivel' }}</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ $benefitsValue }}</p>
            <p class="mt-1 text-xs font-semibold text-brand-dark">{{ $benefitsCta ?? 'Ver beneficios' }} →</p>
        </button>
    @else
        <x-ui.kpi-card
            :label="$benefitsCfg['label'] ?? 'Beneficios de tu nivel'"
            :value="$benefitsValue"
            :hint="$benefitsCfg['hint'] ?? null"
            accent="warning"
            :compact="true"
        >
            <x-slot:icon>
                <x-ui.icon name="gift" class="h-5 w-5" />
            </x-slot:icon>
        </x-ui.kpi-card>
    @endif
</div>
