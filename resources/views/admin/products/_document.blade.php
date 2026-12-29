{{--
Partial of admin/products/form: a stored document with its download and delete links.
- Expects: $product, $document.
--}}
<p class="flex items-baseline gap-3 text-xs">
    <a href="{{ $document->isProtected() ? route('admin.products.documents.download', [$product, $document]) : \App\Modules\Shared\Support\PublicMediaUrl::fromPublicDisk($document->path) }}" target="_blank" rel="noopener" class="min-w-0 truncate font-medium text-brand-dark hover:underline">{{ $document->filename }}</a>
    <x-ui.delete-media-button :action="route('admin.products.documents.destroy', [$product, $document])" confirm="¿Eliminar este documento?" class="flex-none" />
</p>
