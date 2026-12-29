<?php

namespace App\Modules\Orders\Services;

use App\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderStatusHistory;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentStatus;
use App\Modules\Shared\Enums\ShippingCarrier;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Centralizes legal order status transitions and their inventory side effects.
 *
 * Callers should not update order.status directly when a transition may change
 * stock or requires status history. This service validates the enum transition,
 * records audit history and applies local HOLD side effects when crossing the
 * set of statuses that consume stock. ContaPyme stock synchronization is an
 * independent process and must not block a status transition.
 */
class OrderStatusTransitionService
{
    public function __construct(
        private readonly OrderInventoryService $orderInventoryService,
    ) {}

    /**
     * Move an order to a new status and record the change atomically.
     * The tracking number and carrier are only used when dispatching.
     *
     * @throws DomainException when the transition is illegal or misses a required note
     */
    public function transition(
        Order $order,
        OrderStatus $toStatus,
        ?User $actor = null,
        ?string $note = null,
        ?string $trackingNumber = null,
        ?string $shippingCarrier = null,
    ): Order {
        $fromStatus = $order->status;

        if ($fromStatus === $toStatus) {
            throw new DomainException('La cotización ya se encuentra en el estado seleccionado.');
        }

        if (! $fromStatus->canTransitionTo($toStatus)) {
            throw new DomainException("No se permite cambiar de {$fromStatus->value} a {$toStatus->value}.");
        }

        $normalizedNote = $this->normalizeNote($note);

        $shipping = $toStatus === OrderStatus::Dispatched ? $this->shippingAttributes($trackingNumber, $shippingCarrier) : [];

        if ($toStatus === OrderStatus::Dispatched && $normalizedNote === null && $shipping === []) {
            throw new DomainException('Escribe el número de guía. Si el envío no tiene, explica en la nota cómo se entrega.');
        }

        if ($toStatus !== OrderStatus::Dispatched && $toStatus->requiresTransitionNote() && $normalizedNote === null) {
            throw new DomainException('Este cambio de estado requiere una nota de trazabilidad.');
        }

        $this->assertPaymentAllows($order, $toStatus);

        if ($fromStatus === OrderStatus::Submitted && $toStatus === OrderStatus::Sold) {
            return $this->transitionSubmittedToSold($order, $actor, $normalizedNote);
        }

        return DB::transaction(function () use ($order, $fromStatus, $toStatus, $actor, $normalizedNote, $shipping): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status !== $fromStatus) {
                throw new DomainException('El pedido cambió de estado mientras se procesaba la solicitud. Intenta de nuevo.');
            }

            $this->assertPaymentAllows($lockedOrder, $toStatus);

            $updates = [
                'status' => $toStatus,
                ...$shipping,
            ];

            if ($toStatus === OrderStatus::Cancelled) {
                // Nothing left to pay: the expiry command must not mail the customer about it.
                $updates['payment_reservation_expires_at'] = null;
            }

            if ($toStatus === OrderStatus::Submitted && $lockedOrder->payment_status === PaymentStatus::NotApplicable) {
                $updates['quote_expires_at'] = QuoteExpiryService::newDeadline();
                $updates['quote_expired_at'] = null;
            }

            if ($toStatus === OrderStatus::Sold) {
                // A sale only releases the local HOLD. Any stale legacy
                // reconciliation state must not continue to describe the order
                // as blocked by ContaPyme.
                $updates['inventory_reconciliation_status'] = null;
                $updates['inventory_reconciliation_attempted_at'] = null;
                $updates['inventory_reconciled_at'] = null;
                $updates['inventory_reconciliation_error'] = null;
            }

            $lockedOrder->update($updates);

            $lockedOrder->statusHistory()->create([
                'from_status' => $fromStatus->value,
                'to_status' => $toStatus->value,
                'changed_by_user_id' => $actor?->id,
                'note' => $normalizedNote,
            ]);

            if (! $this->statusConsumesInventory($fromStatus) && $this->statusConsumesInventory($toStatus)) {
                $this->orderInventoryService->holdForOrder($lockedOrder, $actor, 'status_submitted');
            }

            if ($this->statusConsumesInventory($fromStatus) && ! $this->statusConsumesInventory($toStatus)) {
                $this->orderInventoryService->releaseForOrder($lockedOrder, $actor, 'status_'.$toStatus->value);
            }

            return $lockedOrder->refresh();
        });
    }

    /**
     * Add or correct the shipment data of an order that already left.
     *
     * @return bool whether something changed
     *
     * @throws DomainException when the order has not been dispatched or the data is incomplete
     */
    public function updateShipping(Order $order, ?User $actor, ?string $trackingNumber, ?string $shippingCarrier): bool
    {
        $shipping = $this->shippingAttributes($trackingNumber, $shippingCarrier);

        if ($shipping === []) {
            throw new DomainException('Escribe el número de guía.');
        }

        return DB::transaction(function () use ($order, $actor, $shipping): bool {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->hasLeftWarehouse()) {
                throw new DomainException('La guía se escribe al marcar el pedido como despachado.');
            }

            $locked->fill($shipping);

            if (! $locked->isDirty()) {
                return false;
            }

            $locked->save();
            $locked->statusHistory()->create([
                'from_status' => $locked->status->value,
                'to_status' => $locked->status->value,
                'changed_by_user_id' => $actor?->id,
                'note' => "Guía {$locked->tracking_number} de {$locked->shippingCarrierLabel()}.",
                'metadata' => ['type' => OrderStatusHistory::SHIPPING_UPDATED],
            ]);

            return true;
        });
    }

    /**
     * @return array{}|array{tracking_number: string, shipping_carrier: string}
     *
     * @throws DomainException when the carrier is missing and the number does not tell it
     */
    private function shippingAttributes(?string $trackingNumber, ?string $shippingCarrier): array
    {
        $tracking = trim((string) $trackingNumber);

        if ($tracking === '') {
            return [];
        }

        $carrier = ShippingCarrier::resolveValue($shippingCarrier, $tracking);

        if ($carrier === null) {
            throw new DomainException('Escribe la transportadora: no la reconocemos por el número de guía.');
        }

        return ['tracking_number' => $tracking, 'shipping_carrier' => $carrier];
    }

    /**
     * Store the initial status history row once after order creation.
     */
    public function recordInitialStatus(Order $order, ?User $actor = null, ?string $note = null): void
    {
        if ($order->statusHistory()->exists()) {
            return;
        }

        $order->statusHistory()->create([
            'from_status' => null,
            'to_status' => $order->status->value,
            'changed_by_user_id' => $actor?->id,
            'note' => $this->normalizeNote($note),
        ]);
    }

    /**
     * @throws DomainException when a pay order would advance without a validated payment
     */
    private function assertPaymentAllows(Order $order, OrderStatus $toStatus): void
    {
        if (! in_array($toStatus, [OrderStatus::Sold, OrderStatus::Dispatched], true) || $order->isPaymentSettled()) {
            return;
        }

        $action = $toStatus === OrderStatus::Sold ? 'marcar como vendido' : 'despachar';

        throw new DomainException(
            "No se puede {$action} este pedido hasta validar el pago. Estado del pago: {$order->payment_status->label()}."
        );
    }

    private function normalizeNote(?string $note): ?string
    {
        $trimmed = trim((string) $note);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * Whether this status should hold stock out of available inventory.
     */
    private function statusConsumesInventory(OrderStatus $status): bool
    {
        return $status === OrderStatus::Submitted;
    }

    private function transitionSubmittedToSold(
        Order $order,
        ?User $actor,
        ?string $note,
    ): Order {
        return DB::transaction(function () use ($order, $actor, $note): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Submitted) {
                throw new DomainException('Solo un pedido Registrado puede marcarse como Vendido.');
            }

            $this->assertPaymentAllows($locked, OrderStatus::Sold);

            // An expired quote has no units left to release: ContaPyme may already have
            // discounted them with the invoice, so holding them again could fail.
            if (! $locked->isQuoteExpired() && ! $this->orderInventoryService->hasActiveHold($locked)) {
                throw new DomainException('El pedido Registrado no tiene un HOLD activo. Corrige la reserva antes de vender.');
            }

            $this->orderInventoryService->releaseForOrder($locked, $actor, 'status_sold');

            $locked->update([
                'status' => OrderStatus::Sold,
                'inventory_reconciliation_status' => null,
                'inventory_reconciliation_attempted_at' => null,
                'inventory_reconciled_at' => null,
                'inventory_reconciliation_error' => null,
            ]);

            $locked->statusHistory()->create([
                'from_status' => OrderStatus::Submitted->value,
                'to_status' => OrderStatus::Sold->value,
                'changed_by_user_id' => $actor?->id,
                'note' => $note,
            ]);

            return $locked->refresh();
        });
    }
}
