{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\UserAdminController::create/edit.
- Expects: $user, $companies (free ones, plus its own), $companyId, $listUrl, $invitationDays and, when editing, $invitationSentAt.
- Owns: name, email, role and company with a single save button. Access, links and deletion are separate actions in the side column.
- Notes: nobody types passwords for others; the person gets a link by email.
--}}
<x-app-layout>
    @php
        $isEdit = $user->exists;
        $isMe = $isEdit && $user->is(auth()->user());
        $role = old('role', $user->role->value);
        $selectedCompany = (int) old('distributor_id', $companyId);
    @endphp

    <x-slot name="header">
        <x-ui.page-header :title="$isEdit ? $user->name : 'Nueva cuenta de acceso'">
            @if($isEdit)
                <x-slot name="meta">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-admin.users.state :user="$user" :invitation-sent-at="$invitationSentAt" />
                        <span>Cuenta creada el {{ $user->created_at?->format('d/m/Y') }}</span>
                    </div>
                </x-slot>
            @endif
            <x-slot name="actions">
                <a href="{{ $listUrl }}" class="btn btn-secondary justify-center whitespace-nowrap">Volver a cuentas</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <div class="{{ $isEdit ? 'company-page' : 'max-w-3xl' }}">
        <form method="POST"
              action="{{ $isEdit ? route('admin.users.update', $user) : route('admin.users.store') }}"
              class="min-w-0"
              data-loading-form
              data-unsaved-guard
              data-confirm=""
              data-confirm-danger
              x-data="{ role: @js($role) }"
              x-bind:data-confirm="role === 'admin' && {{ $isEdit && $user->isAdmin() ? 'false' : 'true' }} ? 'Esta persona podrá ver y cambiar todo: pedidos, precios, empresas y cuentas.' : ''">
            @csrf
            @if($isEdit)
                @method('PUT')
            @endif

            <x-ui.card class="p-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label" for="user-name">Nombre *</label>
                        <x-ui.input id="user-name" name="name" :value="old('name', $user->name)" maxlength="120" required />
                        <x-input-error :messages="$errors->get('name')" />
                    </div>
                    <div>
                        <label class="form-label" for="user-email">Correo *</label>
                        <x-ui.input id="user-email" name="email" type="email" :value="old('email', $user->email)" maxlength="160" autocapitalize="none" autocomplete="off" required />
                        <p class="form-help">Con este correo inicia sesión.</p>
                        <x-input-error :messages="$errors->get('email')" />
                    </div>
                    <div>
                        <label class="form-label" for="user-role">Rol *</label>
                        @if($isMe)
                            <input type="hidden" name="role" value="admin">
                            <p id="user-role" class="text-sm font-medium text-slate-900">Administrador</p>
                            <p class="form-help">No puedes cambiar tu propio rol: perderías el acceso a este panel.</p>
                        @else
                            <x-ui.select id="user-role" name="role" x-model="role" required>
                                <option value="distributor" @selected($role === 'distributor')>Cliente</option>
                                <option value="admin" @selected($role === 'admin')>Administrador</option>
                            </x-ui.select>
                            <p class="form-help" x-text="role === 'admin' ? 'Entra a este panel y puede cambiar todo.' : 'Entra al catálogo, ve sus precios y hace pedidos.'"></p>
                        @endif
                        <x-input-error :messages="$errors->get('role')" />
                    </div>
                    @unless($isMe)
                        <div x-show="role === 'distributor'" @if($role !== 'distributor') x-cloak @endif>
                            <label class="form-label" for="user-company">Empresa *</label>
                            <x-ui.select id="user-company" name="distributor_id" x-bind:required="role === 'distributor'">
                                <option value="">Elige una empresa</option>
                                @foreach($companies as $company)
                                    <option value="{{ $company->id }}" @selected($selectedCompany === $company->id)>{{ $company->name }}</option>
                                @endforeach
                            </x-ui.select>
                            <p class="form-help">
                                {{ $companies->isEmpty() ? 'Todas las empresas activas ya tienen cuenta.' : 'Solo aparecen empresas activas que no tienen cuenta.' }}
                                <a href="{{ route('admin.distributors.create') }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">Crear empresa</a>
                            </p>
                            <x-input-error :messages="$errors->get('distributor_id')" />
                        </div>
                    @endunless
                </div>

                @unless($isEdit)
                    <p class="mt-5 border-t border-slate-200 pt-4 text-sm text-slate-600">Le enviaremos un correo con un enlace para que escriba su propia contraseña. Sirve durante {{ $invitationDays }} días.</p>
                @endunless
            </x-ui.card>

            <div class="product-save">
                <p class="min-w-0 text-sm text-slate-600" data-unsaved-note hidden>Tienes cambios sin guardar</p>
                <button type="submit" class="btn btn-primary ml-auto justify-center" data-loading-label="Guardando…">{{ $isEdit ? 'Guardar cambios' : 'Crear cuenta e invitar' }}</button>
            </div>
        </form>

        @if($isEdit)
            <aside class="min-w-0 space-y-4">
                <x-ui.card class="p-5">
                    <h2 class="card-title">Acceso</h2>
                    <p class="mt-2 text-sm text-slate-600">
                        @if($user->last_login_at)
                            Última entrada: <span class="font-medium text-slate-900">{{ $user->last_login_at->format('d/m/Y H:i') }}</span>
                        @else
                            Sin entradas registradas.
                        @endif
                    </p>
                    @if($user->is_active && $user->email_verified_at === null)
                        <p class="mt-1 text-sm text-slate-600">
                            @if($invitationSentAt === null)
                                No ha confirmado su correo. Con la invitación lo confirma y escribe su contraseña.
                            @elseif($invitationSentAt->copy()->addDays($invitationDays)->isPast())
                                La invitación venció el {{ $invitationSentAt->copy()->addDays($invitationDays)->format('d/m/Y') }}.
                            @else
                                Invitación enviada el {{ $invitationSentAt->format('d/m/Y H:i') }}. Falta que escriba su contraseña.
                            @endif
                        </p>
                    @elseif(! $user->is_active)
                        <p class="mt-1 text-sm text-slate-600">Está desactivada: no puede entrar al portal.</p>
                    @endif

                    <div class="mt-3 space-y-2">
                        @if($isMe)
                            <p class="text-sm text-slate-600">Es tu cuenta. Tu contraseña se cambia en <a href="{{ route('profile.edit') }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">Mi perfil</a>.</p>
                        @else
                            <x-admin.users.link-form :user="$user" :invitation-sent-at="$invitationSentAt" class="btn btn-secondary w-full justify-center" />
                            <x-admin.users.access-form :user="$user" class="btn {{ $user->is_active ? 'btn-secondary' : 'btn-primary' }} w-full justify-center" />
                        @endif
                    </div>
                </x-ui.card>

                @if($user->distributor)
                    <x-ui.card class="p-5">
                        <h2 class="card-title">Empresa</h2>
                        <p class="mt-2 text-sm font-medium text-slate-900">{{ $user->distributor->name }}</p>
                        <p class="text-sm text-slate-600">{{ $user->distributor->nit ? 'NIT '.$user->distributor->nit : 'Sin NIT' }}</p>
                        <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm font-semibold">
                            <a href="{{ route('admin.distributors.edit', $user->distributor) }}" class="focus-ring rounded text-brand-dark hover:underline">Ver empresa</a>
                            @if($user->orders_count > 0)
                                <a href="{{ route('admin.orders.index', ['distributor_id' => $user->distributor_id]) }}" class="focus-ring rounded text-brand-dark hover:underline">Ver pedidos</a>
                            @endif
                        </div>
                    </x-ui.card>
                @endif

                @if(! $isMe && $user->orders_count === 0)
                    <div class="px-1">
                        <x-admin.users.delete-form :user="$user" class="focus-ring rounded text-sm font-medium text-red-700 hover:underline" />
                    </div>
                @endif
            </aside>
        @endif
    </div>
</x-app-layout>
