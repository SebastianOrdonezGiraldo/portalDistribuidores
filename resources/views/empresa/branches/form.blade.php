@php $isEdit = $branch->exists; @endphp
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header
            :title="$isEdit ? 'Editar sucursal' : 'Nueva sucursal'"
            subtitle="Una dirección donde recibes pedidos."
        >
            <x-slot name="actions">
                <a href="{{ route('empresa.branches.index') }}" class="btn btn-secondary">Cancelar</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <form
        method="POST"
        action="{{ $isEdit ? route('empresa.branches.update', $branch) : route('empresa.branches.store') }}"
        class="max-w-xl"
        data-loading-form
    >
        @csrf
        @if($isEdit) @method('PUT') @endif

        <x-ui.card class="p-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="form-label" for="branch-name">Nombre de la sucursal *</label>
                    <x-ui.input id="branch-name" name="name" :value="old('name', $branch->name)" required placeholder="Ej: Sede principal, Bodega norte" />
                    <x-input-error :messages="$errors->get('name')" />
                </div>
                <div class="sm:col-span-2">
                    <label class="form-label" for="branch-address">Dirección *</label>
                    <x-ui.input id="branch-address" name="address" :value="old('address', $branch->address)" maxlength="180" required placeholder="Calle, número, barrio" />
                    <x-input-error :messages="$errors->get('address')" />
                </div>
                <div>
                    <label class="form-label" for="branch-city">Ciudad *</label>
                    <x-ui.input id="branch-city" name="city" :value="old('city', $branch->city)" maxlength="120" required placeholder="Ciudad" />
                    <x-input-error :messages="$errors->get('city')" />
                </div>
                <div>
                    <label class="form-label" for="branch-department">Departamento *</label>
                    <x-ui.select id="branch-department" name="department" required>
                        <option value="">Selecciona un departamento</option>
                        @foreach($departments as $department)
                            <option value="{{ $department }}" @selected(old('department', $branch->department) === $department)>{{ $department }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-input-error :messages="$errors->get('department')" />
                </div>
                <fieldset class="border-t border-slate-200 pt-4 sm:col-span-2">
                    <legend class="float-left w-full text-sm font-semibold text-slate-900">Quién recibe (opcional)</legend>
                    <p class="form-help clear-both">Si lo dejas vacío, recibe {{ $distributor->contact_name ?: 'el contacto de tu empresa' }}{{ $distributor->phone ? ', '.$distributor->phone : '' }}.</p>
                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label" for="branch-contact">Nombre</label>
                            <x-ui.input id="branch-contact" name="contact_name" :value="old('contact_name', $branch->contact_name)" maxlength="120" />
                            <x-input-error :messages="$errors->get('contact_name')" />
                        </div>
                        <div>
                            <label class="form-label" for="branch-phone">Teléfono</label>
                            <x-ui.input id="branch-phone" type="tel" name="phone" :value="old('phone', $branch->phone)" maxlength="40" />
                            <x-input-error :messages="$errors->get('phone')" />
                        </div>
                    </div>
                </fieldset>
                <div class="border-t border-slate-200 pt-4 sm:col-span-2">
                    <input type="hidden" name="is_default" value="0">
                    <x-ui.checkbox
                        name="is_default"
                        value="1"
                        :checked="(bool) old('is_default', $branch->is_default)"
                        label="Usar esta dirección en mis pedidos"
                        help="Podrás elegir otra al confirmar cada pedido. Si no marcas ninguna, se usa la dirección de tu empresa."
                    />
                </div>
            </div>

            <div class="mt-6 flex justify-end gap-2">
                <a href="{{ route('empresa.branches.index') }}" class="btn btn-secondary">Cancelar</a>
                <x-ui.button type="submit" variant="primary" data-loading-label="Guardando...">
                    {{ $isEdit ? 'Guardar cambios' : 'Crear sucursal' }}
                </x-ui.button>
            </div>
        </x-ui.card>
    </form>
</x-app-layout>
