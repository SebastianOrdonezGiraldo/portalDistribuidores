<x-app-layout>
    @php($statusValue = $distributor->status?->value)

    <x-slot name="header">
        <x-ui.page-header title="Datos de Empresa" subtitle="Los usamos para llenar tus próximos pedidos. Los pedidos ya hechos no cambian.">
            <x-slot name="meta">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="stat-pill">Estado: {{ $statusValue === 'active' ? 'Activo' : 'Suspendido' }}</span>
                </div>
            </x-slot>
            <x-slot name="actions">
                <a href="{{ route('empresa.dashboard') }}" class="btn btn-secondary">Inicio</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @include('empresa.profile.partials.identity')

    <form method="POST" action="{{ route('empresa.profile.update') }}" class="mt-4 space-y-4">
        @csrf
        @method('PUT')

        <div class="grid items-start gap-4 xl:grid-cols-2">
            {{-- Dirección --}}
            <x-ui.card class="p-5">
                <h2 class="card-title">Dirección</h2>
                @if($orderBranch)
                    <p class="mt-1 text-sm text-slate-600">
                        Tus pedidos no usan esta dirección, sino la sucursal <strong class="font-semibold text-slate-900">{{ $orderBranch->name }}</strong>.
                        <a href="{{ route('empresa.branches.index') }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">Ver sucursales</a>
                    </p>
                @endif
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="form-label" for="company-address">Dirección Principal *</label>
                        <x-ui.input id="company-address" name="address" :value="old('address', $distributor->address)" placeholder="Calle 80 # 30-15" required />
                        <x-input-error :messages="$errors->get('address')" />
                    </div>
                    <div>
                        <label class="form-label" for="company-city">Ciudad *</label>
                        <x-ui.input id="company-city" name="city" :value="old('city', $distributor->city)" placeholder="Bogotá" required />
                        <x-input-error :messages="$errors->get('city')" />
                    </div>
                    <div>
                        <label class="form-label" for="company-department">Departamento *</label>
                        <x-ui.select id="company-department" name="department" required>
                            <option value="">Selecciona un departamento</option>
                            @foreach($departments as $department)
                                <option value="{{ $department }}" @selected(old('department', $distributor->department) === $department)>{{ $department }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-input-error :messages="$errors->get('department')" />
                    </div>
                </div>
            </x-ui.card>

            {{-- Contacto --}}
            <x-ui.card class="p-5">
                <h2 class="card-title">Información de Contacto</h2>
                <p class="mt-1 text-sm text-slate-500">Datos del contacto principal de la empresa.</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label" for="company-contact-name">Nombre del contacto *</label>
                        <x-ui.input id="company-contact-name" name="contact_name" :value="old('contact_name', $distributor->contact_name)" placeholder="Juan Pérez" required />
                        <x-input-error :messages="$errors->get('contact_name')" />
                    </div>
                    <div>
                        <label class="form-label" for="company-contact-email">Correo de contacto *</label>
                        <x-ui.input id="company-contact-email" name="contact_email" type="email" :value="old('contact_email', $distributor->contact_email)" placeholder="contacto@empresa.com" required />
                        <x-input-error :messages="$errors->get('contact_email')" />
                    </div>
                    <div>
                        <label class="form-label" for="company-phone">Teléfono *</label>
                        <x-ui.input id="company-phone" name="phone" :value="old('phone', $distributor->phone)" placeholder="300 000 0000" required />
                        <x-input-error :messages="$errors->get('phone')" />
                    </div>
                </div>
            </x-ui.card>

        </div>

        <div class="sticky bottom-3 z-20 rounded-2xl border border-slate-200 bg-white p-3 shadow-panel">
            <div class="flex flex-wrap items-center justify-end gap-2">
                <a href="{{ route('empresa.dashboard') }}" class="btn btn-secondary">Cancelar</a>
                <button type="submit" class="btn btn-primary" data-loading-label="Guardando...">Guardar cambios</button>
            </div>
        </div>
    </form>
</x-app-layout>
