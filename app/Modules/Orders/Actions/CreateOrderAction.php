<?php

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Orders\DTOs\CreateOrderData;
use App\Modules\Orders\DTOs\TierAdvisorData;
use App\Modules\Orders\Events\OrderPlaced;
use App\Modules\Orders\Exceptions\CheckoutCartGoneException;
use App\Modules\Orders\Exceptions\DuplicateOrderSubmissionException;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Pricing\DistributorTierResolver;
use App\Modules\Orders\Pricing\OrderPricingCalculator;
use App\Modules\Orders\Pricing\OrderPricingLine;
use App\Modules\Orders\Pricing\OrderPricingResult;
use App\Modules\Orders\Pricing\OrderPricingSnapshotMapper;
use App\Modules\Orders\Pricing\TierPrice;
use App\Modules\Orders\Services\CommerceTierAdvisorProvider;
use App\Modules\Orders\Services\OrderAdvisorResolver;
use App\Modules\Orders\Services\OrderInventoryService;
use App\Modules\Orders\Services\OrderStatusTransitionService;
use App\Modules\Orders\Services\Payment\OrderPaymentService;
use App\Modules\Orders\Support\ConsumedCheckoutKeys;
use App\Modules\Orders\Support\OrderLineVat;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentStatus;
use App\Modules\Shared\Exceptions\DomainException;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates the canonical order from checkout data.
 *
 * This action owns the order transaction: it resolves active products/variants,
 * prices each line once through OrderPricingCalculator, snapshots line data
 * (including tier pricing and commercial rule decisions), assigns the final OC
 * number, creates local HOLDs for submitted orders and dispatches OrderPlaced only
 * when no internal approval is pending.
 *
 * Idempotency: when CreateOrderData carries an idempotency key (for web checkout,
 * the identity of the cart instance, see CartService::checkoutKey()), the key is
 * written on the order row (UNIQUE index). A repeated or concurrent submission
 * with the same key never creates a second order nor second HOLDs; it raises
 * DuplicateOrderSubmissionException with the original order instead.
 * $lockSource runs first in the order transaction (lock + verify the cart row)
 * and $consumeSource runs last (delete that exact row), so the lock order is
 * carts → products/variants → cart_items for every writer.
 */
class CreateOrderAction
{
    public const CONSUMED_CART_MESSAGE = 'Este carrito ya se usó para un pedido. Agrega de nuevo los productos, por favor.';

    public function __construct(
        private readonly OrderStatusTransitionService $orderStatusTransitionService,
        private readonly OrderInventoryService $orderInventoryService,
        private readonly DistributorTierResolver $tierResolver,
        private readonly OrderPricingCalculator $orderPricingCalculator,
        private readonly OrderPaymentService $orderPaymentService,
        private readonly OrderPricingSnapshotMapper $snapshotMapper,
        private readonly CommerceTierAdvisorProvider $advisorProvider,
        private readonly OrderAdvisorResolver $orderAdvisorResolver,
    ) {}

    /**
     * Persist an order and its items from normalized checkout data.
     *
     * @param  Closure|null  $lockSource  first statement of the order transaction (lock and verify the cart)
     * @param  Closure|null  $consumeSource  last statement of the order transaction (delete the exact cart)
     *
     * @throws DomainException when the cart cannot become a valid order
     * @throws DuplicateOrderSubmissionException when the idempotency key was already used by this owner
     */
    public function execute(?User $user, CreateOrderData $data, ?Closure $lockSource = null, ?Closure $consumeSource = null): Order
    {
        $this->guardAgainstReplay($user, $data->idempotencyKey);
        $this->guardAgainstConsumedKey($data->idempotencyKey);

        $productIds = collect($data->items)->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->all();
        $variantIds = collect($data->items)
            ->pluck('variant_id')
            ->filter(fn ($id) => $id !== null)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        $products = Product::active()
            ->whereIn('id', $productIds)
            ->withCount(['variants as active_variants_count' => fn ($query) => $query->active()])
            ->get()
            ->keyBy('id');
        $variants = ProductVariant::active()
            ->whereIn('id', $variantIds)
            ->with('attributeValue.attribute')
            ->get()
            ->keyBy('id');

        if ($products->isEmpty()) {
            throw new DomainException('No hay productos válidos en el pedido.');
        }

        // Null for guests/admins: priced as Plata, not subject to commercial minimums.
        $distributorTier = $user?->distributor?->tier;
        $pricingTier = $distributorTier ?? $this->tierResolver->resolve($user);
        $calculatorInput = $this->buildCalculatorInput($data->items, $products, $variants);

        if ($calculatorInput === []) {
            throw new DomainException('El carrito no puede generar una orden vacía.');
        }

        $pricing = $this->orderPricingCalculator->calculate($distributorTier, $calculatorInput);

        // Pricing fallback and advisor identity are intentionally independent.
        // Guests/admins can be priced as Plata without having a real distributor tier.
        $advisorTier = $user?->isDistributor() ? $user->distributor?->tier : null;
        $advisor = $advisorTier !== null
            ? $this->advisorProvider->forTier($advisorTier)
            : null;

        if ($pricing->effectiveTotalCents <= 0) {
            throw new DomainException('El carrito no puede generar una orden vacía.');
        }

        if (! $pricing->checkoutAllowed()) {
            $missing = TierPrice::centsToDecimal($pricing->minimumOrderMissingAmountCents());
            $minimum = TierPrice::centsToDecimal($pricing->minimumOrderAmountCents());
            $tierLabel = ($pricing->minimumOrderDecision->tier ?? $pricingTier)->badgeLabel();

            throw new DomainException(
                "Pedido mínimo para {$tierLabel}: \${$this->formatPesosFromDecimal($minimum)}. Te faltan \${$this->formatPesosFromDecimal($missing)}."
            );
        }

        if ($data->isPayIntent() && $data->paymentMethod === null) {
            throw new DomainException('Selecciona un método de pago para continuar.');
        }

        try {
            $order = $this->persistOrder($user, $data, $pricing, $pricingTier, $advisor, $lockSource, $consumeSource);
        } catch (CheckoutCartGoneException $exception) {
            // Waited on the cart row lock while a concurrent checkout of the same
            // cart committed: answer with that order if it exists.
            $this->guardAgainstReplay($user, $data->idempotencyKey);

            throw $exception;
        } catch (UniqueConstraintViolationException $exception) {
            // Concurrent submission with the same key: PostgreSQL makes the loser
            // wait on the UNIQUE index until the winner commits, then fails here.
            // Its whole transaction (items + HOLDs) was rolled back.
            if ($data->idempotencyKey !== null) {
                $this->guardAgainstReplay($user, $data->idempotencyKey);
                // The key is consumed but its order was deleted afterwards.
                $this->guardAgainstConsumedKey($data->idempotencyKey);
            }

            throw $exception;
        }

        return $order;
    }

    /**
     * Find the order already created for this submission key, scoped to its owner.
     *
     * An order of another owner is reported as not found, so the answer never
     * distinguishes a foreign key from an unknown one. Guest orders (no owner)
     * still need a session-level access check by the caller.
     */
    public function findSubmittedOrder(?User $user, ?string $idempotencyKey): ?Order
    {
        if ($idempotencyKey === null || $idempotencyKey === '') {
            return null;
        }

        $order = Order::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($order === null) {
            return null;
        }

        $ownerId = $order->user_id !== null ? (int) $order->user_id : null;

        if ($ownerId !== ($user?->id !== null ? (int) $user->id : null)) {
            return null;
        }

        return $order;
    }

    private function guardAgainstReplay(?User $user, ?string $idempotencyKey): void
    {
        $existing = $this->findSubmittedOrder($user, $idempotencyKey);

        if ($existing !== null) {
            throw new DuplicateOrderSubmissionException($existing);
        }
    }

    /**
     * A cart instance becomes at most one order, even after that order is deleted.
     */
    private function guardAgainstConsumedKey(?string $idempotencyKey): void
    {
        if (ConsumedCheckoutKeys::isConsumed($idempotencyKey)) {
            throw new DomainException(self::CONSUMED_CART_MESSAGE);
        }
    }

    /**
     * Lock every product and variant of the order in id order (the order used by
     * OrderInventoryService) before order_items are inserted. Each item insert
     * takes FOR KEY SHARE on its product and variant through the foreign keys;
     * upgrading to FOR UPDATE later (HOLDs) would let two checkouts sharing a
     * product each hold the share lock the other needs (deadlock 40P01).
     */
    private function lockInventoryRows(OrderPricingResult $pricing): void
    {
        $productIds = $pricing->lines
            ->map(fn (OrderPricingLine $line): int => (int) $line->product->id)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $variantIds = $pricing->lines
            ->map(fn (OrderPricingLine $line): ?int => $line->variant !== null ? (int) $line->variant->id : null)
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        Product::query()->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->pluck('id');

        if ($variantIds !== []) {
            ProductVariant::query()->whereIn('id', $variantIds)->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    private function persistOrder(
        ?User $user,
        CreateOrderData $data,
        OrderPricingResult $pricing,
        DistributorTier $pricingTier,
        ?TierAdvisorData $advisor,
        ?Closure $lockSource,
        ?Closure $consumeSource,
    ): Order {
        return DB::transaction(function () use ($user, $data, $pricing, $pricingTier, $advisor, $lockSource, $consumeSource) {
            // First: lock and verify the source (cart row) before any inventory row.
            if ($lockSource !== null) {
                $lockSource();
            }

            // Second: products and variants, before any row that references them.
            $this->lockInventoryRows($pricing);

            $status = $data->requiresApproval
                ? OrderStatus::PendingApproval
                : OrderStatus::Submitted;

            $isPay = $data->isPayIntent() && $data->paymentMethod !== null;
            $paymentStatus = $isPay ? PaymentStatus::PendingUpload : PaymentStatus::NotApplicable;
            $reservationExpiresAt = $isPay
                ? now()->addMinutes($this->orderPaymentService->reservationTtlMinutes())
                : null;

            $order = Order::create(array_merge([
                'distributor_id' => $user?->distributor_id,
                'user_id' => $user?->id,
                'oc_number' => Order::OC_PREFIX.'TMP-'.Str::upper(Str::random(8)),
                // First write of the transaction: a concurrent duplicate blocks here,
                // before any item or HOLD is written.
                'idempotency_key' => $data->idempotencyKey,
                'guest_session_hash' => $user === null ? $data->guestSessionHash : null,
                'contact_name' => $data->contactName,
                'contact_email' => $data->contactEmail,
                'phone' => $data->phone,
                'company_name' => $data->companyName,
                'company_nit' => $data->companyNit,
                'company_address' => $data->companyAddress,
                'city' => $data->city,
                'department' => $data->department,
                'notes' => $data->notes,
                'status' => $status,
                'payment_status' => $paymentStatus,
                'payment_method' => $isPay ? $data->paymentMethod : null,
                'payment_reservation_expires_at' => $reservationExpiresAt,
                'distributor_tier_snapshot' => $pricingTier,
                'total_amount' => 0,
            ], $this->snapshotMapper->headerAttributes($pricing), $this->orderAdvisorResolver->snapshotAttributes($advisor)));

            if ($data->idempotencyKey !== null) {
                ConsumedCheckoutKeys::record($data->idempotencyKey, (int) $order->id);
            }

            foreach ($pricing->lines as $line) {
                $order->items()->create(array_merge([
                    'product_id' => $line->product->id,
                    'product_variant_id' => $line->variant?->id,
                    'product_name_snapshot' => $line->product->name,
                    'sku_snapshot' => $line->product->sku,
                    'variant_attribute_snapshot' => $line->variant?->attributeValue?->attribute?->name,
                    'variant_value_snapshot' => $line->variant?->attributeValue?->value,
                    'qty' => $line->qty,
                    'unit_label' => $line->unitLabel,
                ], $this->snapshotMapper->linePriceAttributes($line), OrderLineVat::snapshotAttributes($line->product)));
            }

            $order->update([
                'total_amount' => $pricing->effectiveTotalDecimal(),
                'oc_number' => sprintf(Order::OC_PREFIX.'%0'.Order::OC_PADDING.'d', $order->id),
            ]);

            if ($status === OrderStatus::Submitted) {
                $this->orderInventoryService->holdForOrder($order, $user, 'checkout_submitted');
            }

            $order->refresh();

            // Status history and the PDF/email chain are part of the same unit of
            // work: once the idempotency key is committed, a retry only replays the
            // order, so nothing after the commit may be required for it to be
            // complete. With the database queue (QUEUE_CONNECTION=database) the
            // queued jobs commit or roll back together with the order.
            $this->orderStatusTransitionService->recordInitialStatus(
                $order,
                $user,
                'Estado inicial registrado al crear la cotización.'
            );

            if (! $data->requiresApproval) {
                event(new OrderPlaced($order));
            }

            // Last: delete the exact source row. Deleting it earlier would hold its
            // cart_items rows while waiting for products, the reverse of catalog
            // deletes (products → cart_items cascade): a deadlock cycle.
            if ($consumeSource !== null) {
                $consumeSource();
            }

            return $order;
        });
    }

    /**
     * @param  array<int, array{product_id:int, variant_id?:int|null, qty:int, unit_label?:string}>  $items
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, ProductVariant>  $variants
     * @return list<array{product: Product, variant: ProductVariant|null, qty: int, unit_label: string}>
     */
    private function buildCalculatorInput(array $items, Collection $products, Collection $variants): array
    {
        $input = [];

        foreach ($items as $item) {
            $product = $products->get((int) $item['product_id']);

            if (! $product) {
                continue;
            }

            $variantId = isset($item['variant_id']) ? (int) $item['variant_id'] : null;
            $variant = null;

            if ($variantId > 0) {
                $variant = $variants->get($variantId);

                if (! $variant || (int) $variant->product_id !== (int) $product->id) {
                    continue;
                }
            } elseif ((int) ($product->active_variants_count ?? 0) > 0) {
                continue;
            }

            $input[] = [
                'product' => $product,
                'variant' => $variant,
                'qty' => max(1, (int) $item['qty']),
                'unit_label' => $item['unit_label'] ?? 'unidades',
            ];
        }

        return $input;
    }

    private function formatPesosFromDecimal(string $decimal): string
    {
        [$whole] = array_pad(explode('.', $decimal, 2), 2, '0');

        return number_format((int) $whole, 0, ',', '.');
    }
}
