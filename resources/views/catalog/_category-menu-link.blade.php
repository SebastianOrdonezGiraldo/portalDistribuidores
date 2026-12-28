{{--
View contract:
- Source: catalog/index category menu (desktop filter bar).
- Expects: $category, $depth, $categoryUrlFor and $search from the parent view.
- Owns: one link per category, with its children indented below it.
--}}
<a
    href="{{ $categoryUrlFor($category->id) }}"
    @if($depth > 0) style="padding-left: {{ 0.75 + $depth }}rem" @endif
    @if($search->categoryId === $category->id) aria-current="true" @endif
>{{ $category->name }}</a>
@foreach($category->children as $child)
    @include('catalog._category-menu-link', ['category' => $child, 'depth' => $depth + 1])
@endforeach
