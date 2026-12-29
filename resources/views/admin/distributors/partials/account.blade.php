{{-- Login of the company. Expects: $distributor, $invitationSentAt, $invitationDays. --}}
@php
    $account = $distributor->user;
    $isWaiting = $account !== null && $account->email_verified_at === null;
    $isExpired = $invitationSentAt?->copy()->addDays($invitationDays)->isPast() ?? false;
@endphp
<x-ui.card class="p-5">
    <h2 class="card-title">Cuenta de acceso</h2>

    @if($account)
        <p class="mt-2 break-all text-sm font-medium text-slate-900">{{ $account->email }}</p>
        <p class="text-sm text-slate-600">{{ $account->name }}{{ $account->is_active ? '' : ' · Cuenta desactivada' }}</p>
        <a href="{{ route('admin.users.edit', $account) }}" class="focus-ring mt-1 inline-block rounded text-sm font-semibold text-brand-dark hover:underline">Editar cuenta</a>
    @else
        <p class="mt-2 text-sm text-slate-600">Nadie de esta empresa puede entrar al portal todavía.</p>
    @endif

    @if($isWaiting || ! $account)
        @if($isWaiting)
            <p class="mt-3 text-sm text-slate-700">
                @if($invitationSentAt === null)
                    Todavía no ha confirmado su correo. Con la invitación lo confirma y escribe su contraseña.
                @elseif($isExpired)
                    La invitación venció el {{ $invitationSentAt->copy()->addDays($invitationDays)->format('d/m/Y') }}.
                @else
                    Invitación enviada el {{ $invitationSentAt->format('d/m/Y H:i') }}. Falta que escriba su contraseña.
                @endif
            </p>
        @endif

        @if(! $distributor->isActive())
            @unless($account)
                <p class="mt-3 text-sm text-slate-700">Podrás invitar a su contacto cuando la empresa esté activa.</p>
            @endunless
        @elseif(! $account && (blank($distributor->contact_name) || blank($distributor->contact_email)))
            <p class="mt-3 text-sm text-slate-700">Escribe y guarda el nombre y el correo del contacto para poder invitarlo.</p>
        @elseif(! $account || $account->is_active)
            <form method="POST" action="{{ route('admin.distributors.invitation', $distributor) }}" class="mt-3" data-confirm="Enviaremos a {{ $account->email ?? $distributor->contact_email }} un enlace para crear su contraseña. ¿Continuar?">
                @csrf
                <button type="submit" class="btn btn-secondary w-full justify-center">{{ $account ? ($invitationSentAt ? 'Enviar otra invitación' : 'Enviar invitación') : 'Crear cuenta e invitar' }}</button>
            </form>
        @endif
    @endif
</x-ui.card>
