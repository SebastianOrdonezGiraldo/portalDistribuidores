{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\ProductAdminController::create/edit.
- Expects: $product, $categories, $variantAttributes, $indexContextQuery and, when editing, $priceChanges.
- Owns: create/edit form rendering, upload fields, photo order, price history, and old-input recovery.
- Styles: resources/css/admin/products.css. Behaviour: resources/js/admin/product-form.js.
- Notes: validation, upload limits, media attachment, SKU checks, and variant sync stay in requests/actions/services.
--}}
<x-app-layout>
    {{-- Form state normalizes old input, existing product data, variants, and upload limits for create/edit mode. --}}
    @php
        $isEdit = $product->exists;
        $isContaPymeStockManaged = $isEdit && $product->isStockManagedByContaPyme();
        $indexContextQuery = $indexContextQuery ?? [];
        $isActiveRaw = old('is_active', $product->is_active ?? true);
        $isActiveChecked = filter_var($isActiveRaw, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        $isNewRaw = old('is_new', $product->is_new ?? false);
        $isNewChecked = filter_var($isNewRaw, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        $newUntilValue = old('new_until', $product->new_until?->format('Y-m-d'));
        $newStatusProduct = new \App\Modules\Catalog\Models\Product;
        $newStatusProduct->forceFill([
            'is_new' => $isNewChecked ?? false,
            'new_until' => filled($newUntilValue) ? $newUntilValue : null,
        ]);
        $newStatusText = $newStatusProduct->newStatusText();
        $isVatExcludedRaw = old('is_vat_excluded', $product->is_vat_excluded ?? false);
        $isVatExcludedChecked = filter_var($isVatExcludedRaw, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        $existingVariantRows = $isEdit
            ? $product->activeVariantsCollection()->map(fn ($variant) => [
                'value' => $variant->attributeValue?->value,
                'price' => $variant->price,
                'silver_price' => $variant->silver_price,
                'stock' => $variant->stock,
            ])->values()->all()
            : [];
        $variantRows = old('variants', $existingVariantRows);
        $variantRows = is_array($variantRows) ? array_values($variantRows) : [];
        $hasVariantsChecked = filter_var(old('has_variants', $isEdit && $product->hasConfigurableVariants()), FILTER_VALIDATE_BOOLEAN);
        if ($hasVariantsChecked && $variantRows === []) {
            $variantRows[] = ['value' => '', 'price' => '', 'silver_price' => '', 'stock' => ''];
        }
        $selectedVariantAttributeId = old('variant_attribute_id', $product->variant_attribute_id);
        $newVariantAttributeName = old('new_variant_attribute_name');
        $uploadLimits = \App\Modules\Catalog\Support\ProductUploadLimits::viewData();
        $mediaUploadError = $errors->first('media_upload');
        // "45.000" on screen; NumberInput reads it back. What cannot be read stays as it was typed.
        $amount = static fn ($value): string => is_numeric($value)
            ? number_format((float) $value, fmod((float) $value, 1.0) === 0.0 ? 0 : 2, ',', '.')
            : (string) $value;
        $documentFields = [
            'tech_sheet' => ['Ficha técnica', \App\Modules\Shared\Enums\DocumentType::TechSheet, 'ficha técnica'],
            'manual' => ['Manual de usuario', \App\Modules\Shared\Enums\DocumentType::Manual, 'manual de usuario'],
            'invima' => ['INVIMA', \App\Modules\Shared\Enums\DocumentType::Invima, 'INVIMA'],
            'quick_guide' => ['Guía rápida', \App\Modules\Shared\Enums\DocumentType::QuickGuide, 'guía rápida del producto'],
        ];
        $documentsByType = $isEdit ? $product->documents->groupBy('type') : collect();
        $otherDocuments = $isEdit ? $product->documents->reject(fn ($document) => in_array($document->type, array_map(fn ($field) => $field[1]->value, $documentFields), true)) : collect();
    @endphp

    <x-slot name="header">
        <x-ui.page-header :title="$isEdit ? $product->name : 'Nuevo producto'" class="product-form-header">
            @if($isEdit)
                <x-slot name="meta">
                    {{ $product->sku }} · {{ $product->is_active ? 'Activo' : 'Inactivo: los clientes no lo ven' }} · Editado {{ $product->updated_at?->diffForHumans() }}
                </x-slot>
            @endif
            <x-slot name="actions">
                <div class="flex gap-2">
                    <a href="{{ route('admin.products.index', $indexContextQuery) }}" class="btn btn-secondary flex-1 justify-center whitespace-nowrap">Volver a productos</a>
                    @if($isEdit && $product->is_active)
                        <a href="{{ route('products.show', $product) }}" target="_blank" rel="noopener" class="btn btn-secondary flex-1 justify-center whitespace-nowrap">Ver como cliente</a>
                    @endif
                </div>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <form method="POST"
          enctype="multipart/form-data"
          action="{{ $isEdit ? route('admin.products.update', $product) : route('admin.products.store') }}"
          data-loading-form
          data-unsaved-guard
          data-product-form
          @if($isContaPymeStockManaged)
              data-contapyme-stock-managed="1"
          @endif
          data-sku-check-url="{{ route('admin.products.check-sku') }}"
          data-sku-ignore="{{ $isEdit ? $product->id : '' }}"
          data-total-max-kb="{{ $uploadLimits['request_max_kb'] }}"
          data-total-max-text="{{ $uploadLimits['request_max_size_label'] }}">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif
        {{-- Enter must save, never press the first delete button of the page. --}}
        <button type="submit" class="hidden" tabindex="-1" aria-hidden="true"></button>
        @foreach($indexContextQuery as $key => $value)
            <input type="hidden" name="index_context[{{ $key }}]" value="{{ $value }}">
        @endforeach

        <div class="product-form">
            <div class="min-w-0 space-y-4">
                <x-ui.card class="p-4 sm:p-5" id="identificacion-producto">
                    <h2 class="card-title">Datos del producto</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="form-label" for="name">Nombre *</label>
                            <x-ui.input id="name" name="name" :value="old('name', $product->name)" required maxlength="160" />
                            <x-input-error :messages="$errors->get('name')" />
                        </div>
                        <div>
                            <label class="form-label" for="sku">SKU *</label>
                            <x-ui.input id="sku" name="sku" :value="old('sku', $product->sku)" required data-sku-input />
                            <p class="form-help" data-sku-feedback></p>
                            <x-input-error :messages="$errors->get('sku')" />
                        </div>
                        <div>
                            <label class="form-label" for="category_id">Categoría *</label>
                            <x-ui.select id="category_id" name="category_id" required>
                                <option value="">Seleccionar</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>{{ $category->name }}{{ $category->is_active ? '' : ' (oculta)' }}</option>
                                @endforeach
                            </x-ui.select>
                            <x-input-error :messages="$errors->get('category_id')" />
                        </div>
                        <div>
                            <label class="form-label" for="brand">Marca</label>
                            <x-ui.input id="brand" name="brand" :value="old('brand', $product->brand)" placeholder="Ej. 3M, BD, Omron" />
                            <x-input-error :messages="$errors->get('brand')" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="form-label" for="description">Descripción</label>
                            <x-ui.textarea id="description" name="description" rows="5" placeholder="Para qué sirve, qué incluye y sus medidas.">{{ old('description', $product->description) }}</x-ui.textarea>
                            <x-input-error :messages="$errors->get('description')" />
                        </div>
                    </div>
                </x-ui.card>

                <x-ui.card class="p-4 sm:p-5" id="precios-producto">
                    <h2 class="card-title">Precios y existencias</h2>
                    <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3">
                        <div class="product-form__prices" data-simple-prices data-price-pair>
                            <div>
                                <label class="form-label" for="price">Precio Oro *</label>
                                <x-ui.input id="price" name="price" type="text" inputmode="decimal" autocomplete="off" :value="$amount(old('price', $product->price))" required data-amount data-gold-price />
                                <x-input-error :messages="$errors->get('price')" />
                            </div>
                            <div>
                                <label class="form-label" for="silver_price">Precio Plata *</label>
                                <x-ui.input id="silver_price" name="silver_price" type="text" inputmode="decimal" autocomplete="off" :value="$amount(old('silver_price', $product->silver_price))" required data-amount data-silver-price />
                                <x-input-error :messages="$errors->get('silver_price')" />
                            </div>
                            <p class="col-span-2 text-xs font-medium text-amber-800" data-price-notice aria-live="polite" hidden></p>
                        </div>
                        <div>
                            <label class="form-label" for="stock">Existencias</label>
                            <x-ui.input id="stock" name="stock" type="text" inputmode="decimal" autocomplete="off" :value="$amount($isContaPymeStockManaged ? $product->stock : old('stock', $product->stock))" :disabled="$isContaPymeStockManaged" placeholder="Sin definir" data-amount />
                            <p class="form-help">
                                @if($isContaPymeStockManaged)
                                    Gestionado por ContaPyme.
                                @elseif(! $isEdit)
                                    Obligatorias para publicarlo.
                                @endif
                                @if((float) $product->reserved_stock > 0)
                                    {{ $amount($product->reserved_stock) }} apartadas en pedidos.
                                @endif
                            </p>
                            <x-input-error :messages="$errors->get('stock')" />
                        </div>
                        <p class="col-span-2 self-center text-sm text-slate-600 sm:col-span-2 sm:order-first" data-variant-prices-note hidden>Los clientes ven el precio de cada variante, más abajo.</p>
                        <div class="col-span-full">
                            <input type="hidden" name="is_vat_excluded" value="0">
                            <x-ui.checkbox name="is_vat_excluded" value="1" :checked="$isVatExcludedChecked ?? false" label="Producto excluido de IVA" />
                            <x-input-error :messages="$errors->get('is_vat_excluded')" />
                        </div>
                    </div>

                    <div class="mt-4 border-t border-slate-200 pt-4" id="variantes-producto">
                        <input type="hidden" name="has_variants" value="0">
                        <x-ui.checkbox name="has_variants" value="1" :checked="$hasVariantsChecked" label="Este producto tiene variantes (color, talla…)" data-has-variants-toggle />

                        <div class="mt-4 space-y-4 {{ $hasVariantsChecked ? '' : 'hidden' }}" data-variant-section>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="form-label" for="variant_attribute_id">Qué cambia entre variantes</label>
                                    <x-ui.select id="variant_attribute_id" name="variant_attribute_id" data-variant-attribute-select>
                                        <option value="">Seleccionar</option>
                                        @foreach($variantAttributes as $attribute)
                                            <option value="{{ $attribute->id }}" @selected((string) $selectedVariantAttributeId === (string) $attribute->id)>{{ $attribute->name }}</option>
                                        @endforeach
                                    </x-ui.select>
                                    <x-input-error :messages="$errors->get('variant_attribute_id')" />
                                </div>
                                <div>
                                    <label class="form-label" for="new_variant_attribute_name">O escribe uno nuevo</label>
                                    <x-ui.input id="new_variant_attribute_name" name="new_variant_attribute_name" :value="$newVariantAttributeName" placeholder="Ej. Color, Talla, Peso" />
                                    <x-input-error :messages="$errors->get('new_variant_attribute_name')" />
                                </div>
                            </div>

                            @if($isContaPymeStockManaged)
                                <p class="text-sm text-amber-800">ContaPyme administra las existencias de cada variante. Aquí puedes cambiar precios y nombres.</p>
                            @endif

                            <div class="space-y-2" data-variant-rows>
                                @foreach($variantRows as $index => $row)
                                    @include('admin.products._variant-row', ['index' => $index, 'row' => $row])
                                @endforeach
                            </div>
                            <button type="button" class="btn btn-secondary" data-variant-add-row>Agregar variante</button>
                            <x-input-error :messages="$errors->get('variants')" />
                        </div>

                        <template data-variant-template>
                            @include('admin.products._variant-row', ['index' => '__INDEX__', 'row' => []])
                        </template>
                    </div>
                </x-ui.card>

                <x-ui.card class="p-4 sm:p-5" id="media-documentos">
                    <h2 class="card-title">Fotos</h2>
                    <div data-upload-feedback class="{{ $mediaUploadError ? '' : 'hidden' }} mt-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900" tabindex="-1">
                        <p class="font-semibold">No pudimos cargar los archivos.</p>
                        <p class="mt-1" data-upload-feedback-message>{{ $mediaUploadError }}</p>
                    </div>

                    @if($isEdit && $product->photos->isNotEmpty())
                        <ul class="product-photos" data-photo-list>
                            @foreach($product->photos->sortByDesc('is_primary') as $photo)
                                <li class="product-photo" data-photo>
                                    <input type="hidden" name="photo_order[]" value="{{ $photo->id }}">
                                    <img src="{{ $photo->url('small') }}" alt="Foto {{ $loop->iteration }}" class="product-photo__image" loading="lazy">
                                    <span class="product-photo__main">Principal</span>
                                    <div class="product-photo__actions">
                                        @if($product->photos->count() > 1)
                                            <button type="button" data-photo-move="-1" aria-label="Mover la foto {{ $loop->iteration }} antes"><x-ui.icon name="arrow-left" class="h-4 w-4" /></button>
                                            <button type="button" data-photo-move="1" aria-label="Mover la foto {{ $loop->iteration }} después"><x-ui.icon name="arrow-right" class="h-4 w-4" /></button>
                                        @endif
                                        <x-ui.delete-media-button :action="route('admin.products.photos.destroy', [$product, $photo])" confirm="¿Eliminar esta foto?" class="ml-auto" />
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if($product->photos->count() > 1)
                            <p class="mt-2 text-xs text-slate-500">La primera es la principal: es la que se ve en el catálogo. Muévelas con las flechas y guarda.</p>
                        @endif
                    @endif

                    <div class="mt-4">
                        <label class="form-label" for="photos">{{ $isEdit && $product->photos->isNotEmpty() ? 'Agregar fotos' : 'Subir fotos' }}</label>
                        <x-ui.input id="photos" type="file" name="photos[]" accept="image/*" multiple
                            data-max-size-kb="{{ $uploadLimits['photo_max_size_kb'] }}"
                            data-max-size-text="{{ $uploadLimits['photo_max_size_label'] }}"
                            data-upload-label="fotos del producto"
                            data-max-files="{{ $uploadLimits['photo_max_files'] }}" />
                        <p class="form-help">Hasta {{ $uploadLimits['photo_max_files'] }} fotos JPG o PNG de {{ $uploadLimits['photo_max_size_label'] }} cada una.</p>
                        <x-input-error :messages="$errors->get('photos')" />
                        <x-input-error :messages="$errors->get('photos.*')" />
                    </div>
                </x-ui.card>

                <x-ui.card class="p-4 sm:p-5" id="documentos-producto">
                    <h2 class="card-title">Documentos y video</h2>
                    <p class="mt-1 text-sm text-slate-600">Archivos PDF. Subir uno nuevo reemplaza el anterior.</p>
                    <div class="mt-2 divide-y divide-slate-200">
                        @foreach($documentFields as $field => [$label, $type, $uploadLabel])
                            <div class="product-file">
                                <div class="min-w-0">
                                    <label class="text-sm font-semibold text-slate-700" for="{{ $field }}">{{ $label }}</label>
                                    @forelse($documentsByType->get($type->value, collect()) as $document)
                                        @include('admin.products._document', ['document' => $document])
                                    @empty
                                        <p class="text-xs text-slate-500">Sin archivo · hasta {{ $uploadLimits[$field.'_max_size_label'] }}</p>
                                    @endforelse
                                </div>
                                <div class="min-w-0">
                                    <x-ui.input id="{{ $field }}" type="file" name="{{ $field }}" accept="application/pdf"
                                        data-max-size-kb="{{ $uploadLimits[$field.'_max_size_kb'] }}"
                                        data-max-size-text="{{ $uploadLimits[$field.'_max_size_label'] }}"
                                        data-upload-label="{{ $uploadLabel }}" />
                                    <x-input-error :messages="$errors->get($field)" />
                                </div>
                            </div>
                        @endforeach
                        @foreach($otherDocuments as $document)
                            <div class="product-file">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-700">{{ $document->typeLabel() }}</p>
                                    @include('admin.products._document', ['document' => $document])
                                </div>
                            </div>
                        @endforeach
                        <div class="product-file">
                            <div class="min-w-0">
                                <label class="text-sm font-semibold text-slate-700" for="video_url">Video</label>
                                @if($isEdit)
                                    @foreach($product->videos as $video)
                                        <p class="flex items-baseline gap-3 text-xs">
                                            <a href="{{ $video->url }}" target="_blank" rel="noopener" class="min-w-0 truncate font-medium text-brand-dark hover:underline">{{ $video->url }}</a>
                                            <x-ui.delete-media-button :action="route('admin.products.videos.destroy', [$product, $video])" confirm="¿Eliminar este video?" class="flex-none" />
                                        </p>
                                    @endforeach
                                @endif
                            </div>
                            <div class="min-w-0">
                                <x-ui.input id="video_url" type="url" name="video_url" :value="old('video_url')" placeholder="https://youtube.com/…" />
                                <x-input-error :messages="$errors->get('video_url')" />
                            </div>
                        </div>
                    </div>
                </x-ui.card>
            </div>

            <aside class="min-w-0 space-y-4">
                <x-ui.card class="p-4 sm:p-5" id="visibilidad-comercial">
                    <h2 class="card-title">Publicación</h2>
                    <div class="mt-3 space-y-4">
                        <div>
                            <input type="hidden" name="is_active" value="0">
                            <x-ui.checkbox name="is_active" value="1" :checked="$isActiveChecked ?? false" label="Los clientes pueden verlo" />
                            <x-input-error :messages="$errors->get('is_active')" />
                        </div>
                        <div>
                            <input type="hidden" name="is_new" value="0">
                            <x-ui.checkbox name="is_new" value="1" :checked="$isNewChecked ?? false" label="Marcar como producto nuevo" />
                            <x-input-error :messages="$errors->get('is_new')" />
                        </div>
                        <div>
                            <label class="form-label" for="new_until">Mostrar como nuevo hasta</label>
                            <x-ui.input id="new_until" name="new_until" type="date" :value="$newUntilValue" />
                            <p class="form-help">{{ $isEdit ? $newStatusText.'. ' : '' }}Sin fecha, queda como nuevo hasta que lo desmarques.</p>
                            <x-input-error :messages="$errors->get('new_until')" />
                        </div>
                    </div>
                </x-ui.card>

                @if($isEdit)
                    <x-ui.card class="p-4 sm:p-5" id="historial-precios">
                        <h2 class="card-title">Historial de precios</h2>
                        @if($priceChanges->isEmpty())
                            <p class="mt-2 text-sm text-slate-600">Todavía no hay cambios. Desde ahora queda quién cambió cada precio.</p>
                        @else
                            <ul class="mt-2 divide-y divide-slate-100">
                                @foreach($priceChanges->take(5) as $change)
                                    @include('admin.products._price-change', ['change' => $change])
                                @endforeach
                            </ul>
                            @if($priceChanges->count() > 5)
                                <details class="mt-1">
                                    <summary class="focus-ring cursor-pointer rounded text-sm font-medium text-brand-dark">Ver anteriores</summary>
                                    <ul class="mt-1 divide-y divide-slate-100">
                                        @foreach($priceChanges->skip(5) as $change)
                                            @include('admin.products._price-change', ['change' => $change])
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        @endif
                    </x-ui.card>
                @endif
            </aside>
        </div>

        <div class="product-save">
            <p class="min-w-0 text-sm text-slate-600" data-unsaved-note hidden>Tienes cambios sin guardar</p>
            <button type="submit" class="btn btn-primary ml-auto justify-center" data-loading-label="Guardando…">{{ $isEdit ? 'Guardar cambios' : 'Crear producto' }}</button>
        </div>
    </form>
</x-app-layout>
