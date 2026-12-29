{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\OrderAdminController::edit.
- Expects: $order with items, $departments, $catalogOptions for adding products and $pricingRule for the live total.
- Owns: admin page header; the form lives in orders/partials/edit-form.
- Notes: editable-state checks and update validation stay in OrderAdminController/UpdateOrderRequest/UpdateOrderAction.
--}}
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header
            title="Editar Pedido {{ $order->oc_number }}"
            subtitle="{{ $order->company_name }}"
        >
            <x-slot name="actions">
                <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-secondary w-full justify-center sm:w-auto">
                    Volver al pedido
                </a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    @include('orders.partials.edit-form', [
        'updateUrl' => route('admin.orders.update', $order),
        'cancelUrl' => route('admin.orders.show', $order),
        'lockIdentity' => false,
    ])
</x-app-layout>
