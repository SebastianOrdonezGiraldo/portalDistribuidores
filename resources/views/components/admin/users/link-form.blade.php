@props(['user', 'invitationSentAt' => null])

{{--
Component contract:
- Props: account (with distributor loaded) and when its pending invitation was sent. Attributes go to the button.
- Use for: sending the invitation, or the link to change the password once the email is confirmed.
- Notes: renders nothing when the person could not enter anyway (AccessAccountService::sendLink).
--}}
@php
    $isInvitation = $user->email_verified_at === null;
    $days = \App\Modules\AuthAccess\Services\AccountInvitationService::daysValid();
    $minutes = (int) config('auth.passwords.users.expire');
@endphp

@if($user->is_active && ! ($user->isDistributor() && $user->distributor?->isActive() === false))
    <form
        action="{{ route('admin.users.link', $user) }}"
        method="POST"
        data-loading-form
        data-confirm="{{ $isInvitation
            ? "Enviaremos a {$user->email} un enlace para crear su contraseña. Sirve durante {$days} días."
            : "Enviaremos a {$user->email} un enlace para cambiar su contraseña. Sirve durante {$minutes} minutos. La actual sigue funcionando hasta que la cambie." }}"
    >
        @csrf
        <button type="submit" {{ $attributes }} data-loading-label="Enviando…">{{ $isInvitation ? ($invitationSentAt ? 'Enviar otra invitación' : 'Enviar invitación') : 'Enviar enlace de contraseña' }}</button>
    </form>
@endif
