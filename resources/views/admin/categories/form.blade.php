{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\CategoryAdminController::create/edit.
- Expects: $category (a list() row when editing), $parents (list() rows it can go in), $synonyms (text).
- Owns: name, place and synonyms with a single save button. Hiding and deleting are separate forms in the side column:
  a form inside another one would mix its fields with these.
--}}
<x-app-layout>
    @php
        $isEdit = $category->exists;
        $parentId = (int) old('parent_id', $category->parent_id);
    @endphp

    <x-slot name="header">
        <x-ui.page-header :title="$isEdit ? $category->name : 'Nueva categoría'">
            @if($isEdit)
                <x-slot name="meta"><x-admin.categories.state :category="$category" /></x-slot>
            @endif
            <x-slot name="actions">
                <a href="{{ route('admin.categories.index') }}" class="btn btn-secondary justify-center whitespace-nowrap">Volver a categorías</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="{{ $isEdit ? 'company-page' : 'max-w-3xl' }}">
        <form method="POST"
              action="{{ $isEdit ? route('admin.categories.update', $category) : route('admin.categories.store') }}"
              class="min-w-0"
              data-loading-form
              data-unsaved-guard>
            @csrf
            @if($isEdit)
                @method('PUT')
            @endif

            <x-ui.card class="p-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label" for="category-name">Nombre *</label>
                        <x-ui.input id="category-name" name="name" :value="old('name', $category->name)" maxlength="120" required />
                        <x-input-error :messages="$errors->get('name')" />
                    </div>
                    <div>
                        <label class="form-label" for="category-parent">Dentro de</label>
                        <x-ui.select id="category-parent" name="parent_id">
                            <option value="">Ninguna: es una categoría principal</option>
                            @foreach($parents as $parent)
                                <option value="{{ $parent->id }}" @selected($parentId === $parent->id)>{{ str_repeat('— ', $parent->depth) }}{{ $parent->name }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-input-error :messages="$errors->get('parent_id')" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="form-label" for="category-synonyms">Sinónimos</label>
                        <x-ui.textarea id="category-synonyms" name="synonyms" rows="4" maxlength="3000" placeholder="pistolas de masaje, masajeadores eléctricos">{{ old('synonyms', $synonyms) }}</x-ui.textarea>
                        <p class="form-help">Otras palabras con las que un cliente buscaría estos productos. Sepáralas con comas.</p>
                        <x-input-error :messages="$errors->get('synonyms')" />
                    </div>
                </div>

                @unless($isEdit)
                    <div class="mt-4 border-t border-slate-200 pt-4">
                        <input type="hidden" name="is_active" value="0">
                        <x-ui.checkbox name="is_active" value="1" :checked="(bool) old('is_active', true)" label="Mostrar en el menú de la tienda" />
                    </div>
                @endunless
            </x-ui.card>

            <div class="product-save">
                <p class="min-w-0 text-sm text-slate-600" data-unsaved-note hidden>Tienes cambios sin guardar</p>
                <button type="submit" class="btn btn-primary ml-auto justify-center" data-loading-label="Guardando…">{{ $isEdit ? 'Guardar cambios' : 'Crear categoría' }}</button>
            </div>
        </form>

        @if($isEdit)
            <aside class="min-w-0 space-y-4">
                <x-ui.card class="p-5">
                    <h2 class="card-title">En la tienda</h2>
                    <p class="mt-2 text-sm text-slate-600">
                        @if($category->in_menu)
                            Aparece en el menú de la tienda.
                        @elseif($category->is_active)
                            No aparece en el menú porque {{ $category->parent_name }} está oculta.
                        @elseif($category->products_count > 0)
                            No aparece en el menú, pero sus productos se siguen vendiendo.
                        @else
                            No aparece en el menú.
                        @endif
                    </p>
                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        @if($category->products_count > 0)
                            <a href="{{ route('admin.products.index', ['category_id' => $category->id]) }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">Ver {{ $category->products_count === 1 ? 'su producto' : "sus {$category->products_count} productos" }}</a>
                        @else
                            <span class="text-slate-500">Sin productos</span>
                        @endif
                        @if($category->in_menu)
                            <a href="{{ route('catalog.index', ['category_id' => $category->id]) }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">Ver en la tienda</a>
                        @endif
                    </div>
                    <div class="mt-3">
                        <x-admin.categories.visibility-form :category="$category" class="btn {{ $category->is_active ? 'btn-secondary' : 'btn-primary' }} w-full justify-center" />
                    </div>
                </x-ui.card>

                @if($category->children->isNotEmpty())
                    <x-ui.card class="p-5">
                        <h2 class="card-title">Subcategorías</h2>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach($category->children as $child)
                                <li><a href="{{ route('admin.categories.edit', $child) }}" class="focus-ring rounded font-medium text-brand-dark hover:underline">{{ $child->name }}</a></li>
                            @endforeach
                        </ul>
                    </x-ui.card>
                @elseif($category->products_count === 0)
                    <div class="px-1">
                        <x-admin.categories.delete-form :category="$category" class="focus-ring rounded text-sm font-medium text-red-700 hover:underline" />
                    </div>
                @endif
            </aside>
        @endif
    </div>
</x-app-layout>
