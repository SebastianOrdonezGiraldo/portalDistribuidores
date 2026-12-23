@props([
    'label',
    'value',
    'href' => null,
    'hint' => null,
    'trend' => null,
    'tone' => 'teal',
    'icon' => 'orders',
])

@php
    $trimmedTrend = is_string($trend) ? trim($trend) : null;
    $trendTone = $trimmedTrend && str_starts_with($trimmedTrend, '+')
        ? 'positive'
        : ($trimmedTrend && str_starts_with($trimmedTrend, '-') ? 'negative' : 'neutral');

    $trendValue = $trimmedTrend;
    $trendContext = null;

    if ($trimmedTrend && preg_match('/^([+-]?\d+(?:[.,]\d+)?%)\s*(.*)$/u', $trimmedTrend, $matches)) {
        $trendValue = $matches[1];
        $trendContext = filled($matches[2] ?? null) ? trim($matches[2]) : null;
    }
@endphp

@if($href)
    <a href="{{ $href }}" class="admin-metric-card admin-metric-card--{{ $tone }}">
        <div class="admin-metric-card__heading">
            <span class="admin-metric-card__icon" aria-hidden="true">
                @switch($icon)
                    @case('orders')
                        <x-ui.icon name="order" />
                        @break
                    @case('users')
                        <x-ui.icon name="users" />
                        @break
                    @case('products')
                        <x-ui.icon name="product" />
                        @break
                    @default
                        <x-ui.icon name="warning" />
                @endswitch
            </span>
            <span class="admin-metric-card__label">{{ $label }}</span>
        </div>

        <p class="admin-metric-card__value">{{ $value }}</p>

        @if($trimmedTrend)
            <p class="admin-metric-card__caption">
                <span class="admin-metric-card__trend admin-metric-card__trend--{{ $trendTone }}">{{ $trendValue }}</span>
                @if($trendContext)
                    <span>{{ $trendContext }}</span>
                @endif
            </p>
        @elseif($hint)
            <p class="admin-metric-card__caption">{{ $hint }}</p>
        @endif
    </a>
@else
    <div class="admin-metric-card admin-metric-card--{{ $tone }}">
        <div class="admin-metric-card__heading">
            <span class="admin-metric-card__icon" aria-hidden="true">
                @switch($icon)
                    @case('orders')
                        <x-ui.icon name="order" />
                        @break
                    @case('users')
                        <x-ui.icon name="users" />
                        @break
                    @case('products')
                        <x-ui.icon name="product" />
                        @break
                    @default
                        <x-ui.icon name="warning" />
                @endswitch
            </span>
            <span class="admin-metric-card__label">{{ $label }}</span>
        </div>

        <p class="admin-metric-card__value">{{ $value }}</p>

        @if($trimmedTrend)
            <p class="admin-metric-card__caption">
                <span class="admin-metric-card__trend admin-metric-card__trend--{{ $trendTone }}">{{ $trendValue }}</span>
                @if($trendContext)
                    <span>{{ $trendContext }}</span>
                @endif
            </p>
        @elseif($hint)
            <p class="admin-metric-card__caption">{{ $hint }}</p>
        @endif
    </div>
@endif
