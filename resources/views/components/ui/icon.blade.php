@props(['name'])

{{--
Component contract:
- Props: name of a file in resources/icons, by what it means (order, branch, cart), not by its shape.
- Use for: every icon of the portal. Size and colour come from classes (h-5 w-5 by default in menus and buttons).
- Notes: decorative by default; the button or link around it carries the accessible name.
--}}
<svg {{ $attributes->merge(['aria-hidden' => 'true', 'focusable' => 'false']) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" fill="currentColor">{!! \App\Modules\Shared\Support\Icon::paths($name) !!}</svg>
