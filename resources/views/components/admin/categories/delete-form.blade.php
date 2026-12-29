@props(['category'])

{{--
Component contract:
- Props: category without products or subcategories. Attributes go to the button.
- Use for: deleting categories created by mistake; the others are hidden.
--}}
<form
    action="{{ route('admin.categories.destroy', $category) }}"
    method="POST"
    data-loading-form
    data-confirm="{{ $category->name }} se borrará{{ $category->synonyms->isEmpty() ? '' : ' con sus sinónimos' }} y no se puede deshacer."
    data-confirm-danger
>
    @csrf
    @method('DELETE')
    <button type="submit" {{ $attributes }} data-loading-label="Eliminando…">Eliminar categoría</button>
</form>
