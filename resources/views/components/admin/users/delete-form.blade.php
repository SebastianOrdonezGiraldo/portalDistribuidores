@props(['user'])

{{--
Component contract:
- Props: account without orders (orders_count) that is not the one of the signed-in admin. Attributes go to the button.
- Use for: deleting accounts created by mistake; the others are deactivated.
--}}
<form
    action="{{ route('admin.users.destroy', $user) }}"
    method="POST"
    data-loading-form
    data-confirm-danger
    data-confirm="{{ "La cuenta de {$user->name} se borrará y no se puede deshacer.".($user->isAdmin()
        ? ' Su nombre también desaparecerá del historial de cambios. Para quitarle solo el acceso, desactívala.'
        : ($user->distributor ? " La empresa {$user->distributor->name} se conserva." : '')) }}"
>
    @csrf
    @method('DELETE')
    <button type="submit" {{ $attributes }} data-loading-label="Eliminando…">Eliminar cuenta</button>
</form>
