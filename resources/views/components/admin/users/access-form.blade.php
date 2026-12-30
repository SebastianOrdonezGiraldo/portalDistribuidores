@props(['user'])

{{--
Component contract:
- Props: account that is not the one of the signed-in admin. Attributes go to the button.
- Use for: deactivating or reactivating an account.
--}}
<form
    action="{{ route('admin.users.access', $user) }}"
    method="POST"
    data-loading-form
    @if($user->is_active) data-confirm-danger @endif
    data-confirm="{{ $user->is_active
        ? "{$user->name} saldrá del portal y no podrá volver a entrar.".($user->isAdmin() ? '' : ' Sus pedidos se conservan.').' Puedes reactivar la cuenta cuando quieras.'
        : "{$user->name} podrá entrar de nuevo con su contraseña de antes." }}"
>
    @csrf
    @method('PATCH')
    <input type="hidden" name="is_active" value="{{ $user->is_active ? 0 : 1 }}">
    <button type="submit" {{ $attributes }} data-loading-label="Guardando…">{{ $user->is_active ? 'Desactivar cuenta' : 'Reactivar cuenta' }}</button>
</form>
