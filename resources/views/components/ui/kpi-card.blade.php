@props(['label', 'value', 'trend' => null, 'hint' => null, 'href' => null, 'accent' => null, 'compact' => false])

{{--
Component contract:
- Props: label, value, optional trend/hint/href/accent.
- Slots: optional icon slot.
- Use for: dashboard/admin metric tiles; href turns the card into a link.
--}}
@php
    $iconBgColors = [
        'brand'   => 'bg-brand-primary/10 text-brand-dark',
        'success' => 'bg-emerald-50 text-emerald-700',
        'warning' => 'bg-amber-50 text-amber-700',
        'danger'  => 'bg-red-50 text-red-700',
        'info'    => 'bg-sky-50 text-sky-700',
        'neutral' => 'bg-slate-100 text-slate-600',
    ];
    $iconBgClass = $iconBgColors[$accent ?? 'neutral'] ?? $iconBgColors['neutral'];

    $trendClass = 'mt-1 text-xs text-slate-500';
    if (is_string($trend)) {
        $trimmedTrend = ltrim($trend);
        if (str_starts_with($trimmedTrend, '+')) {
            $trendClass = 'inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700';
        } elseif (str_starts_with($trimmedTrend, '-')) {
            $trendClass = 'inline-flex items-center rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-700';
        }
    }

    $cardBase = 'card overflow-hidden transition hover:-translate-y-0.5 hover:shadow-soft '.($compact ? 'p-4' : 'p-5');
    $linkExtra = $href ? 'block cursor-pointer hover:border-slate-300' : '';
    $iconSizeClass = $compact ? 'h-9 w-9' : 'h-10 w-10';
    $labelSpacingClass = $compact ? 'mt-3' : 'mt-4';
    $valueSizeClass = $compact ? 'text-2xl' : 'text-3xl';
@endphp

@php
    // Counts are not warnings: only good and bad results get a sign of their own.
    $defaultIcon = match ($accent) {
        'success' => 'success',
        'danger' => 'blocked',
        default => 'chart',
    };
@endphp

@if($href)
    <a href="{{ $href }}" class="{{ $cardBase }} {{ $linkExtra }} group/kpi">
        <div class="flex items-start justify-between gap-2">
            <div class="inline-flex {{ $iconSizeClass }} flex-shrink-0 items-center justify-center rounded-xl {{ $iconBgClass }}">
                @isset($icon)
                    {{ $icon }}
                @else
                    <x-ui.icon :name="$defaultIcon" class="h-5 w-5" />
                @endisset
            </div>
            <div class="flex flex-shrink-0 items-start gap-1">
                @if($trend)
                    <span class="{{ $trendClass }}">{{ $trend }}</span>
                @endif
                <span class="text-slate-400 transition group-hover/kpi:text-brand-dark" aria-hidden="true">
                    <x-ui.icon name="chevron-right" class="h-5 w-5" />
                </span>
            </div>
        </div>
        <p class="{{ $labelSpacingClass }} text-xs font-semibold text-slate-500">{{ $label }}</p>
        <p class="mt-1 {{ $valueSizeClass }} font-semibold tabular-nums text-slate-900">{{ $value }}</p>
        @if($hint && !$trend)
            <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
        @endif
    </a>
@else
    <div class="{{ $cardBase }}">
        <div class="flex items-start justify-between gap-2">
            <div class="inline-flex {{ $iconSizeClass }} flex-shrink-0 items-center justify-center rounded-xl {{ $iconBgClass }}">
                @isset($icon)
                    {{ $icon }}
                @else
                    <x-ui.icon :name="$defaultIcon" class="h-5 w-5" />
                @endisset
            </div>
            @if($trend)
                <span class="{{ $trendClass }}">{{ $trend }}</span>
            @endif
        </div>
        <p class="{{ $labelSpacingClass }} text-xs font-semibold text-slate-500">{{ $label }}</p>
        <p class="mt-1 {{ $valueSizeClass }} font-semibold tabular-nums text-slate-900">{{ $value }}</p>
        @if($hint && !$trend)
            <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
        @endif
    </div>
@endif
