@props(['active' => false, 'icon' => null])

{{--
Component contract:
- Props: active state (its icon is drawn solid); icon name; href and other anchor attributes pass through $attributes.
- Slots: text content.
- Use for: authenticated sidebar navigation links.
--}}
@php
    $base = 'group relative flex min-h-[2.625rem] items-center justify-between rounded-xl px-3 py-2.5 text-sm font-medium transition focus-ring';
    $state = $active
        ? 'bg-brand-primary/15 font-semibold text-brand-dark border border-brand-primary/30 before:absolute before:left-0 before:top-1/2 before:h-4 before:w-0.5 before:-translate-y-1/2 before:rounded-full before:bg-brand-primary'
        : 'border border-transparent text-slate-600 hover:border-slate-200 hover:bg-slate-100 hover:text-slate-900';
@endphp

<a data-sidebar-nav-link {{ $attributes->merge(['class' => $base.' '.$state]) }}>
    <span class="inline-flex items-center gap-2.5">@if($icon)<x-ui.icon :name="$active ? $icon.'-active' : $icon" class="h-5 w-5 flex-shrink-0" />@endif{{ $slot }}</span>
</a>
