{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\ProductImportController::create.
- Owns: the CSV upload. Nothing changes until the next screen (import-review) is confirmed.
--}}
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Importar productos" subtitle="Antes de guardar verás qué cambia en cada producto.">
            <x-slot name="actions">
                <a href="{{ route('admin.products.index') }}" class="btn btn-secondary">Volver a productos</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="grid items-start gap-4 lg:grid-cols-2">
        <x-ui.card class="p-5">
            <h2 class="section-title">1. Prepara el archivo</h2>
            <p class="mt-1 text-sm text-slate-600">Ábrelo en Excel, cámbialo y guárdalo como CSV.</p>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                <a href="{{ route('admin.products.import.template', ['prices' => 1]) }}" class="btn btn-secondary justify-center">Descargar precios actuales</a>
                <a href="{{ route('admin.products.import.template') }}" class="btn btn-secondary justify-center">Plantilla para productos nuevos</a>
            </div>
            <ul class="mt-4 list-disc space-y-1.5 pl-5 text-sm text-slate-600">
                <li>Solo cambian las columnas que trae el archivo. Si solo quieres cambiar precios, deja <strong>sku</strong>, <strong>precio_oro</strong> y <strong>precio_plata</strong>.</li>
                <li>Una celda vacía no borra nada: el producto conserva lo que tenía.</li>
                <li>Puedes escribir 45000, 45.000 o $45.000.</li>
                <li>El stock que administra ContaPyme no se toca.</li>
            </ul>
        </x-ui.card>

        <x-ui.card class="p-5">
            <h2 class="section-title">2. Sube el archivo</h2>
            <form action="{{ route('admin.products.import') }}" method="POST" enctype="multipart/form-data" class="mt-3 space-y-4" data-loading-form>
                @csrf
                <div>
                    <label class="form-label" for="import-file">Archivo CSV</label>
                    <input id="import-file" type="file" name="file" accept=".csv,.txt,text/csv" required
                           class="block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                    <x-input-error :messages="$errors->get('file')" />
                </div>
                <div>
                    <label class="form-label" for="import-action">Qué hacer</label>
                    <x-ui.select id="import-action" name="default_action">
                        <option value="upsert">Actualizar los que existen y crear los nuevos</option>
                        <option value="update">Solo actualizar los que existen</option>
                        <option value="create">Solo crear nuevos</option>
                    </x-ui.select>
                </div>
                <button type="submit" class="btn btn-primary w-full justify-center" data-loading-label="Leyendo archivo…">Revisar cambios</button>
            </form>
        </x-ui.card>
    </div>
</x-app-layout>
