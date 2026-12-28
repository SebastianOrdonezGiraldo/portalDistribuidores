@props(['distributor'])

{{--
Component contract:
- Props: distributor model.
- Slots: none.
- Use for: switching a company to the other tier from a row menu, with confirmation.
--}}
@php
    use App\Modules\Shared\Enums\DistributorTier;

    $toGold = $distributor->tier !== DistributorTier::Gold;
    $newTier = $toGold ? DistributorTier::Gold : DistributorTier::Silver;
    $confirm = "¿Cambiar {$distributor->name} a {$newTier->label()}? ".($toGold
        ? 'Sus carritos abiertos y pedidos nuevos utilizarán precios Oro.'
        : 'Sus carritos abiertos se recalcularán. Los pedidos confirmados conservarán sus precios históricos.');
@endphp

<form method="POST" action="{{ route('admin.distributors.tier.update', $distributor) }}" data-confirm="{{ $confirm }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="tier" value="{{ $newTier->value }}">
    <button type="submit" class="action-item">Cambiar a {{ $newTier->label() }}</button>
</form>
