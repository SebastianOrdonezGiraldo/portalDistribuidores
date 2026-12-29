{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\DistributorAdminController::create/edit.
- Expects: $distributor, $advisors, $listUrl, $invitationDays and, when editing, $identityRequest, $recentOrders,
  $ordersCount, $ordersInProgress, $ordersTotal, $invitationSentAt, $history.
- Owns: company data with a single save button; status, invitation and deletion are separate actions in the side column.
- Styles: resources/css/admin/distributors.css.
- Notes: the status never travels with the form, so the client is always told (DistributorStatusService).
--}}
<x-app-layout>
    @php
        $isEdit = $distributor->exists;
        $isPending = $isEdit && $distributor->status === \App\Modules\Shared\Enums\DistributorStatus::PendingReview;
        $whatsappUrl = $distributor->whatsappUrl();
        $dial = preg_replace('/[^\d+]/', '', (string) $distributor->phone);
        $departments = collect(config('locations.colombia_departments', []))->push($distributor->department)->filter()->unique();
    @endphp

    <x-slot name="header">
        <x-ui.page-header :title="$isEdit ? $distributor->name : 'Nueva empresa distribuidora'">
            @if($isEdit)
                <x-slot name="meta">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.status-badge :status="$distributor->status" />
                        <x-ui.tier-badge :tier="$distributor->tier" size="sm" />
                        <span>En el portal desde {{ $distributor->created_at?->format('d/m/Y') }}</span>
                    </div>
                </x-slot>
            @endif
            <x-slot name="actions">
                <div class="flex flex-wrap gap-2">
                    @if($whatsappUrl)
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary flex-1 justify-center gap-2"><x-ui.icon name="whatsapp" class="h-5 w-5" />WhatsApp</a>
                    @endif
                    @if(strlen($dial) >= 7)
                        <a href="tel:{{ $dial }}" class="btn btn-secondary flex-1 justify-center gap-2"><x-ui.icon name="phone" class="h-5 w-5" />Llamar</a>
                    @endif
                    <a href="{{ $listUrl }}" class="btn btn-secondary flex-1 justify-center whitespace-nowrap">Volver a empresas</a>
                </div>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="{{ $isEdit ? 'company-page' : 'max-w-3xl' }}">
        <div class="min-w-0 space-y-4">
            @if($isPending)
                @include('admin.distributors.partials.access-request')
            @endif

            @if($isEdit && $distributor->status === \App\Modules\Shared\Enums\DistributorStatus::Rejected && $distributor->rejection_reason)
                <x-ui.alert variant="warning" :dismissible="false"><strong>Motivo del rechazo:</strong> {{ $distributor->rejection_reason }}</x-ui.alert>
            @endif

            @if($isEdit && $identityRequest)
                @include('admin.distributors.partials.identity-request')
            @endif

            <form method="POST"
                  action="{{ $isEdit ? route('admin.distributors.update', $distributor) : route('admin.distributors.store') }}"
                  data-loading-form
                  data-unsaved-guard>
                @csrf
                @if($isEdit)
                    @method('PUT')
                @endif

                <x-ui.card class="p-5">
                    <h2 class="card-title">Empresa</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label" for="distributor-name">Razón Social *</label>
                            <x-ui.input id="distributor-name" name="name" :value="old('name', $distributor->name)" maxlength="120" required />
                            <x-input-error :messages="$errors->get('name')" />
                        </div>
                        <div>
                            <label class="form-label" for="distributor-nit">NIT</label>
                            <x-ui.input id="distributor-nit" name="nit" :value="old('nit', $distributor->nit)" maxlength="40" placeholder="900123456" />
                            <x-input-error :messages="$errors->get('nit')" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="form-label" for="distributor-address">Dirección</label>
                            <x-ui.input id="distributor-address" name="address" :value="old('address', $distributor->address)" maxlength="180" />
                            <x-input-error :messages="$errors->get('address')" />
                        </div>
                        <div>
                            <label class="form-label" for="distributor-city">Ciudad</label>
                            <x-ui.input id="distributor-city" name="city" :value="old('city', $distributor->city)" maxlength="120" />
                            <x-input-error :messages="$errors->get('city')" />
                        </div>
                        <div>
                            <label class="form-label" for="distributor-department">Departamento</label>
                            <x-ui.select id="distributor-department" name="department">
                                <option value="">Sin definir</option>
                                @foreach($departments as $department)
                                    <option value="{{ $department }}" @selected(old('department', $distributor->department) === $department)>{{ $department }}</option>
                                @endforeach
                            </x-ui.select>
                            <x-input-error :messages="$errors->get('department')" />
                        </div>
                    </div>

                    <h2 class="card-title mt-6 border-t border-slate-200 pt-5">Contacto</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label" for="distributor-contact-name">Nombre</label>
                            <x-ui.input id="distributor-contact-name" name="contact_name" :value="old('contact_name', $distributor->contact_name)" maxlength="120" />
                            <x-input-error :messages="$errors->get('contact_name')" />
                        </div>
                        <div>
                            <label class="form-label" for="distributor-phone">Teléfono</label>
                            <x-ui.input id="distributor-phone" type="tel" name="phone" :value="old('phone', $distributor->phone)" maxlength="40" />
                            <x-input-error :messages="$errors->get('phone')" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="form-label" for="distributor-contact-email">Correo</label>
                            <x-ui.input id="distributor-contact-email" type="email" name="contact_email" :value="old('contact_email', $distributor->contact_email)" maxlength="120" autocapitalize="none" />
                            @if($isEdit && $distributor->user)
                                <p class="form-help">Cambiarlo no cambia el correo con el que el cliente inicia sesión.</p>
                            @endif
                            <x-input-error :messages="$errors->get('contact_email')" />
                        </div>
                        @unless($isEdit)
                            <div class="sm:col-span-2">
                                <input type="hidden" name="send_invitation" value="0">
                                <x-ui.checkbox name="send_invitation" value="1" :checked="(bool) old('send_invitation', true)" label="Crear su cuenta y enviarle la invitación" help="Recibirá en ese correo un enlace para escribir su propia contraseña. Sirve durante {{ $invitationDays }} días." />
                            </div>
                        @endunless
                    </div>

                    <h2 class="card-title mt-6 border-t border-slate-200 pt-5">Atención comercial</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label" for="distributor-advisor">Asesor{{ $isEdit && ! $distributor->isActive() ? '' : ' *' }}</label>
                            <x-ui.select id="distributor-advisor" name="commercial_advisor_id">
                                <option value="">Sin asesor</option>
                                @foreach($advisors as $advisor)
                                    <option value="{{ $advisor->id }}" @selected((int) old('commercial_advisor_id', $distributor->commercial_advisor_id) === $advisor->id)>{{ $advisor->name }}{{ $advisor->is_active ? '' : ' (inactivo)' }}</option>
                                @endforeach
                            </x-ui.select>
                            <p class="form-help">Recibe los pedidos de esta empresa. No depende del nivel.</p>
                            <x-input-error :messages="$errors->get('commercial_advisor_id')" />
                        </div>
                        <div>
                            @if($isEdit)
                                <label class="form-label" for="distributor-tier">Nivel comercial</label>
                                <x-ui.tier-select id="distributor-tier" name="tier" :value="$distributor->tier->value" />
                                <p class="form-help">Cambia los precios de sus carritos abiertos y pedidos nuevos. Los pedidos ya hechos no cambian.</p>
                                <x-input-error :messages="$errors->get('tier')" />
                            @else
                                <p class="form-label">Nivel comercial</p>
                                <p class="text-sm text-slate-600">Empieza en ICM Plata. Puedes cambiarlo después de crearla.</p>
                            @endif
                        </div>
                    </div>
                </x-ui.card>

                <div class="product-save">
                    <p class="min-w-0 text-sm text-slate-600" data-unsaved-note hidden>Tienes cambios sin guardar</p>
                    <button type="submit" class="btn btn-primary ml-auto justify-center" data-loading-label="Guardando…">{{ $isEdit ? 'Guardar cambios' : 'Crear empresa' }}</button>
                </div>
            </form>
        </div>

        @if($isEdit)
            <aside class="min-w-0 space-y-4">
                @include('admin.distributors.partials.orders')
                @include('admin.distributors.partials.account')
                @unless($isPending)
                    @include('admin.distributors.partials.status')
                @endunless
                @include('admin.distributors.partials.history')

                @if(! $distributor->user && $ordersCount === 0)
                    <form action="{{ route('admin.distributors.destroy', $distributor) }}" method="POST" class="px-1" data-confirm-danger data-confirm="¿Eliminar {{ $distributor->name }}? No se puede deshacer.">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="focus-ring rounded text-sm font-medium text-red-700 hover:underline">Eliminar empresa</button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
</x-app-layout>
