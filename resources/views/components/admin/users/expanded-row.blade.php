@props(['user'])

@php
    use App\Modules\Shared\Enums\UserRole;

    $isAdmin = $user->role === UserRole::Admin;
    $isVerified = filled($user->email_verified_at);
    $ordersCount = (int) ($user->orders_count ?? 0);
    $lastActivityAt = $user->updated_at ?? $user->created_at;

    $ordersUrl = $user->distributor_id
        ? route('admin.orders.index', ['distributor_id' => $user->distributor_id])
        : route('admin.orders.index', ['q' => $user->email]);

    $rolePermissionLabel = $isAdmin
        ? 'Acceso total al panel administrativo'
        : 'Acceso al portal distribuidor';
@endphp

<div class="user-expanded-panel">
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <div class="user-detail-cell">
            <span class="user-detail-icon user-detail-icon--brand" aria-hidden="true">
                <x-ui.icon name="mail" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="user-detail-label">Correo electrónico</p>
                <p class="user-detail-value truncate">{{ $user->email }}</p>
            </div>
        </div>

        <div class="user-detail-cell">
            <span class="user-detail-icon user-detail-icon--info" aria-hidden="true">
                <x-ui.icon name="company" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="user-detail-label">Empresa vinculada</p>
                @if($user->distributor)
                    <p class="user-detail-value truncate">{{ $user->distributor->name }}</p>
                    <a href="{{ route('admin.distributors.edit', $user->distributor) }}" class="user-detail-link">
                        Ver empresa
                        <x-ui.icon name="external" class="h-3 w-3" />
                    </a>
                @else
                    <p class="user-detail-value">Sin empresa</p>
                    <p class="user-detail-meta">Cuenta sin vínculo comercial</p>
                @endif
            </div>
        </div>

        <div class="user-detail-cell">
            <span class="user-detail-icon user-detail-icon--neutral" aria-hidden="true">
                <x-ui.icon name="user" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="user-detail-label">Rol y permisos</p>
                <div class="mt-1"><x-admin.role-badge :role="$user->role" /></div>
                <p class="user-detail-meta">{{ $rolePermissionLabel }}</p>
            </div>
        </div>

        <div class="user-detail-cell">
            <span class="user-detail-icon user-detail-icon--warning" aria-hidden="true">
                <x-ui.icon name="shield" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="user-detail-label">Estado de verificación</p>
                <div class="mt-1"><x-admin.verification-badge :verified-at="$user->email_verified_at" /></div>
                <p class="user-detail-meta">
                    {{ $isVerified ? 'Correo verificado correctamente.' : 'Pendiente de verificación del correo.' }}
                </p>
            </div>
        </div>

        <div class="user-detail-cell">
            <span class="user-detail-icon user-detail-icon--success" aria-hidden="true">
                <x-ui.icon name="order" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="user-detail-label">Pedidos asociados</p>
                <p class="user-detail-value">{{ number_format($ordersCount) }}</p>
                @if($ordersCount > 0)
                    <a href="{{ $ordersUrl }}" class="user-detail-link">Ver pedidos</a>
                @else
                    <p class="user-detail-meta">Sin pedidos registrados</p>
                @endif
            </div>
        </div>

        <div class="user-detail-cell">
            <span class="user-detail-icon user-detail-icon--neutral" aria-hidden="true">
                <x-ui.icon name="clock" class="h-5 w-5" />
            </span>
            <div class="min-w-0">
                <p class="user-detail-label">Último acceso</p>
                <p class="user-detail-value">{{ $lastActivityAt?->format('d/m/Y H:i') ?? '—' }}</p>
                <p class="user-detail-meta">{{ $lastActivityAt?->diffForHumans() ?? 'Sin actividad registrada' }}</p>
            </div>
        </div>
    </div>

    <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-200/80 pt-4">
        <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-secondary gap-2 !px-3 !py-2 text-xs">
            <x-ui.icon name="edit" class="h-4 w-4" />
            Editar cuenta
        </a>
        @unless($isVerified)
            <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-secondary gap-2 !px-3 !py-2 text-xs">
                <x-ui.icon name="send" class="h-4 w-4" />
                Reenviar verificación
            </a>
        @endunless
    </div>
</div>
