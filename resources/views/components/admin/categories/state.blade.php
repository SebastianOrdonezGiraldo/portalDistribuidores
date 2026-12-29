@props(['category'])

{{--
Component contract:
- Props: category from CategoryAdminController::list() (in_menu, parent_name).
- Use for: whether buyers see the category in the store menu and, if not, why.
--}}
@if($category->in_menu)
    <x-ui.badge variant="success">Visible</x-ui.badge>
@elseif($category->is_active)
    <x-ui.badge variant="neutral" title="{{ $category->parent_name }} está oculta">Oculta con {{ $category->parent_name }}</x-ui.badge>
@else
    <x-ui.badge variant="neutral">Oculta</x-ui.badge>
@endif
