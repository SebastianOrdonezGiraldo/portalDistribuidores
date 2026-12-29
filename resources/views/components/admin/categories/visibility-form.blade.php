@props(['category'])

{{--
Component contract:
- Props: category from CategoryAdminController::list() (products_count, children). Attributes go to the button.
- Use for: hiding or showing a category. Only hiding asks first, because it changes what buyers find.
--}}
@php
    $subcategories = $category->children->count();
    $warning = $category->name.' saldrá del menú de la tienda'
        .match (true) {
            $subcategories === 0 => '. ',
            $subcategories === 1 => ', junto con su subcategoría. ',
            default => ", junto con sus {$subcategories} subcategorías. ",
        }
        .match (true) {
            $category->products_count === 0 => '',
            $category->products_count === 1 => 'Su producto se sigue vendiendo y aparece en las búsquedas. ',
            default => "Sus {$category->products_count} productos se siguen vendiendo y aparecen en las búsquedas. ",
        }
        .'Puedes mostrarla de nuevo cuando quieras.';
@endphp
<form
    action="{{ route('admin.categories.status', $category) }}"
    method="POST"
    data-loading-form
    @if($category->is_active) data-confirm="{{ $warning }}" data-confirm-danger @endif
>
    @csrf
    @method('PATCH')
    <input type="hidden" name="is_active" value="{{ $category->is_active ? 0 : 1 }}">
    <button type="submit" {{ $attributes }} data-loading-label="Guardando…">{{ $category->is_active ? 'Ocultar del menú' : 'Mostrar en el menú' }}</button>
</form>
