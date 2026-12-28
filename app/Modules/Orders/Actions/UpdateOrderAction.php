<?php

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\InventoryHold;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Models\OrderStatusHistory;
use App\Modules\Orders\Pricing\CommercePricingRules;
use App\Modules\Orders\Pricing\CommercePricingRulesProvider;
use App\Modules\Orders\Pricing\OrderPricingCalculator;
use App\Modules\Orders\Pricing\OrderPricingLine;
use App\Modules\Orders\Pricing\OrderPricingResult;
use App\Modules\Orders\Pricing\OrderPricingSnapshotMapper;
use App\Modules\Orders\Pricing\TierPrice;
use App\Modules\Orders\Services\OrderInventoryService;
use App\Modules\Orders\Services\OrderStatusTransitionService;
use App\Modules\Orders\Support\OrderLineVat;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Enums\OrderEditor;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Updates an existing quotation/order and fully reprices every final line through
 * OrderPricingCalculator using the commercial rule originally associated to the
 * order (or the current rule for historical orders without a FK).
 */
class UpdateOrderAction
{
    private const ITEMS_LOCKED = 'El cliente ya envió su comprobante por este valor: no se pueden cambiar los productos ni las cantidades. Si el pedido cambió, rechaza el comprobante primero.';

    public function __construct(
        private readonly OrderInventoryService $orderInventoryService,
        private readonly OrderPricingCalculator $orderPricingCalculator,
        private readonly CommercePricingRulesProvider $rulesProvider,
        private readonly OrderPricingSnapshotMapper $snapshotMapper,
        private readonly OrderStatusTransitionService $transitionService,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function execute(
        Order $order,
        array $payload,
        ?User $actor = null,
        OrderEditor $editor = OrderEditor::Company,
    ): Order {
        if ($order->paymentLocksItems()) {
            return $this->updateContactOnly($order, $payload, $actor, $editor);
        }

        $tier = $this->resolveCommercialTier($order);
        $pricingTier = $tier ?? DistributorTier::Silver;
        $lineSpecs = $this->resolveFinalLineSpecs(
            $order,
            $payload['items'] ?? [],
            $payload['new_items'] ?? [],
        );

        $rules = $this->resolveRulesForOrder($order);
        $pricing = $this->orderPricingCalculator->calculate(
            $tier,
            $this->toCalculatorInput($lineSpecs),
            $rules,
        );

        if ($pricing->effectiveTotalCents <= 0) {
            throw new DomainException('La cotización debe conservar al menos un ítem con cantidad mayor a cero.');
        }

        $this->assertMinimumOrderAllowsUpdate($order, $pricing);

        $preparedItems = $this->mapPricedLines($lineSpecs, $pricing);

        return DB::transaction(function () use ($order, $payload, $preparedItems, $pricing, $pricingTier, $actor, $editor): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $editor->canEdit($lockedOrder->status)) {
                throw new DomainException('Esta cotización no puede editarse en su estado actual.');
            }

            if ($lockedOrder->paymentLocksItems()) {
                throw new DomainException(self::ITEMS_LOCKED);
            }

            $previousTotal = (float) $lockedOrder->total_amount;

            // An expired quote can be adjusted without units; reactivating it holds them again.
            $statusConsumesInventory = $this->statusConsumesInventory($lockedOrder->status)
                && ! $lockedOrder->isQuoteExpired();

            // Before writing items: lock every product/variant of the new lines and
            // of the HOLDs that will be readjusted, in the same order as checkout
            // and OrderInventoryService. Inserting items first would take FOR KEY
            // SHARE in line order and could deadlock with a concurrent checkout.
            $existingHolds = InventoryHold::query()
                ->where('order_id', $lockedOrder->id)
                ->get(['product_id', 'product_variant_id']);
            $this->orderInventoryService->lockInventoryRows(
                collect($preparedItems)->pluck('product_id')->merge($existingHolds->pluck('product_id')),
                collect($preparedItems)->pluck('product_variant_id')->merge($existingHolds->pluck('product_variant_id')),
            );

            $lockedOrder->items()->delete();

            foreach ($preparedItems as $itemData) {
                $lockedOrder->items()->create($itemData);
            }

            $lockedOrder->update(array_merge($this->contactAttributes($payload), [
                'distributor_tier_snapshot' => $pricingTier,
                'total_amount' => $pricing->effectiveTotalDecimal(),
            ], $this->snapshotMapper->headerAttributes($pricing)));

            $this->recordUpdate($lockedOrder, $actor, $editor, $previousTotal);

            if ($statusConsumesInventory) {
                $this->orderInventoryService->adjustForEditedOrder($lockedOrder, $actor);
            }

            // Inside the same transaction: if the resubmission fails, the edit
            // is rolled back too instead of leaving a saved but rejected order.
            if ($editor->resubmitsRejectedOrders() && $lockedOrder->status->isRejected()) {
                $lockedOrder = $this->transitionService->transition(
                    $lockedOrder,
                    OrderStatus::PendingApproval,
                    $actor,
                    'Cotización ajustada y reenviada para aprobación interna.',
                );

                $lockedOrder->update(['approval_note' => null]);
            }

            return $lockedOrder->refresh();
        });
    }

    /**
     * The receipt was sent for these products and this total: only the contact and delivery
     * data can still be corrected.
     *
     * @param  array<string, mixed>  $payload
     */
    private function updateContactOnly(Order $order, array $payload, ?User $actor, OrderEditor $editor): Order
    {
        return DB::transaction(function () use ($order, $payload, $actor, $editor): Order {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $editor->canEdit($lockedOrder->status)) {
                throw new DomainException('Esta cotización no puede editarse en su estado actual.');
            }

            // Also stops a form that was open before the receipt arrived.
            if (! $lockedOrder->paymentLocksItems() || $this->changesItems($lockedOrder, $payload)) {
                throw new DomainException(self::ITEMS_LOCKED);
            }

            $lockedOrder->update($this->contactAttributes($payload));
            $this->recordUpdate($lockedOrder, $actor, $editor, (float) $lockedOrder->total_amount);

            return $lockedOrder->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function changesItems(Order $order, array $payload): bool
    {
        $hasNewItems = collect($payload['new_items'] ?? [])
            ->contains(fn (mixed $row): bool => filled($row['catalog_ref'] ?? null) && (int) ($row['qty'] ?? 0) > 0);

        if ($hasNewItems) {
            return true;
        }

        $sent = collect($payload['items'] ?? [])->mapWithKeys(fn (array $row): array => [(int) $row['id'] => (int) $row['qty']]);

        return $sent->isNotEmpty()
            && $sent->sortKeys()->all() !== $order->items()->pluck('qty', 'id')->map(fn ($qty): int => (int) $qty)->sortKeys()->all();
    }

    /**
     * The stored PDF shows this data, so it is made again.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function contactAttributes(array $payload): array
    {
        return [
            'contact_name' => $payload['contact_name'],
            'contact_email' => $payload['contact_email'],
            'phone' => $payload['phone'],
            'company_name' => $payload['company_name'],
            'company_nit' => $payload['company_nit'],
            'company_address' => $payload['company_address'],
            'city' => $payload['city'],
            'department' => $payload['department'],
            'notes' => $payload['notes'] ?? null,
            'pdf_path' => null,
        ];
    }

    private function recordUpdate(Order $order, ?User $actor, OrderEditor $editor, float $previousTotal): void
    {
        $total = (float) $order->total_amount;
        $money = fn (float $amount): string => '$'.number_format($amount, 0, ',', '.');

        $order->statusHistory()->create([
            'from_status' => $order->status->value,
            'to_status' => $order->status->value,
            'changed_by_user_id' => $actor?->id,
            'note' => $editor->historyNote().(abs($total - $previousTotal) < 0.01
                ? ''
                : " El total pasó de {$money($previousTotal)} a {$money($total)}."),
            'metadata' => [
                'type' => OrderStatusHistory::ORDER_UPDATED,
                'scope' => $editor->value,
            ],
        ]);
    }

    /**
     * Commercial tier subject to minimums: only when the order belongs to a distributor.
     * Guests/admin orders (no distributor_id) are priced as Plata but not subject to minimums.
     */
    private function resolveCommercialTier(Order $order): ?DistributorTier
    {
        if ($order->distributor_id === null) {
            return null;
        }

        return $order->distributor_tier_snapshot
            ?? $order->distributor?->tier
            ?? DistributorTier::Silver;
    }

    private function resolveRulesForOrder(Order $order): CommercePricingRules
    {
        if ($order->commerce_pricing_rule_id !== null) {
            return $this->rulesProvider->forId((int) $order->commerce_pricing_rule_id);
        }

        return $this->rulesProvider->current();
    }

    private function assertMinimumOrderAllowsUpdate(Order $order, OrderPricingResult $pricing): void
    {
        if ($pricing->checkoutAllowed()) {
            return;
        }

        // Drafts may remain incomplete; submission/approval paths enforce the minimum later.
        if ($order->status === OrderStatus::Draft) {
            return;
        }

        $missing = TierPrice::centsToDecimal($pricing->minimumOrderMissingAmountCents());
        $minimum = TierPrice::centsToDecimal($pricing->minimumOrderAmountCents());
        $tierLabel = ($pricing->minimumOrderDecision->tier ?? DistributorTier::Silver)->badgeLabel();
        [$missingWhole] = array_pad(explode('.', $missing, 2), 2, '0');
        [$minimumWhole] = array_pad(explode('.', $minimum, 2), 2, '0');

        throw new DomainException(
            "Pedido mínimo para {$tierLabel}: \$".number_format((int) $minimumWhole, 0, ',', '.')
            .'. Te faltan \$'.number_format((int) $missingWhole, 0, ',', '.').'.'
        );
    }

    /**
     * @return list<array{
     *   product: Product,
     *   variant: ProductVariant|null,
     *   qty: int,
     *   unit_label: string,
     *   product_name_snapshot: string,
     *   sku_snapshot: string,
     *   variant_attribute_snapshot: string|null,
     *   variant_value_snapshot: string|null,
     *   is_vat_excluded_snapshot: bool,
     *   vat_rate_snapshot: float,
     *   quoted_prices?: array{gold: string, silver: string}
     * }>
     */
    private function resolveFinalLineSpecs(Order $order, mixed $rawItems, mixed $rawNewItems): array
    {
        if (! is_array($rawItems) || $rawItems === []) {
            throw new DomainException('Debes enviar los ítems de la cotización.');
        }

        /** @var Collection<int, OrderItem> $existingItems */
        $existingItems = $order->items()->with('product', 'productVariant')->get()->keyBy('id');
        $tier = $this->resolveCommercialTier($order) ?? DistributorTier::Silver;
        $kept = [];
        $seen = [];
        $productIds = [];

        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }

            $itemId = (int) ($row['id'] ?? 0);
            $qty = max(0, (int) ($row['qty'] ?? 0));
            $unitLabel = trim((string) ($row['unit_label'] ?? 'unidades'));

            if ($itemId <= 0 || isset($seen[$itemId])) {
                continue;
            }

            $seen[$itemId] = true;
            $existing = $existingItems->get($itemId);

            if (! $existing) {
                throw new DomainException('Se enviaron ítems inválidos para esta cotización.');
            }

            if ($qty <= 0) {
                continue;
            }

            $productIds[] = (int) $existing->product_id;
            $kept[] = [
                'existing' => $existing,
                'qty' => $qty,
                'unit_label' => $unitLabel === '' ? 'unidades' : $unitLabel,
            ];
        }

        $products = Product::query()
            ->whereIn('id', array_values(array_unique($productIds)))
            ->get()
            ->keyBy('id');

        $variants = ProductVariant::query()
            ->whereIn('id', $existingItems->pluck('product_variant_id')->filter()->unique()->all())
            ->with('attributeValue.attribute')
            ->get()
            ->keyBy('id');

        $specs = [];

        foreach ($kept as $keptRow) {
            /** @var OrderItem $existing */
            $existing = $keptRow['existing'];
            $product = $products->get((int) $existing->product_id);

            if (! $product) {
                throw new DomainException('Uno de los productos de la cotización ya no está disponible.');
            }

            $variant = $existing->product_variant_id
                ? $variants->get((int) $existing->product_variant_id)
                : null;

            $specs[] = [
                'product' => $product,
                'variant' => $variant,
                'qty' => $keptRow['qty'],
                'unit_label' => $keptRow['unit_label'],
                'product_name_snapshot' => $existing->product_name_snapshot,
                'sku_snapshot' => $existing->sku_snapshot,
                'variant_attribute_snapshot' => $existing->variant_attribute_snapshot,
                'variant_value_snapshot' => $existing->variant_value_snapshot,
                'is_vat_excluded_snapshot' => (bool) ($existing->is_vat_excluded_snapshot ?? false),
                'vat_rate_snapshot' => (float) ($existing->vat_rate_snapshot ?? OrderLineVat::DEFAULT_RATE),
                'quoted_prices' => $existing->quotedPrices($tier),
            ];
        }

        $specs = [...$specs, ...$this->resolveNewLineSpecs($rawNewItems)];

        if ($specs === []) {
            throw new DomainException('La cotización debe conservar al menos un ítem con cantidad mayor a cero.');
        }

        return $specs;
    }

    /**
     * @return list<array{
     *   product: Product,
     *   variant: ProductVariant|null,
     *   qty: int,
     *   unit_label: string,
     *   product_name_snapshot: string,
     *   sku_snapshot: string,
     *   variant_attribute_snapshot: string|null,
     *   variant_value_snapshot: string|null,
     *   is_vat_excluded_snapshot: bool,
     *   vat_rate_snapshot: float
     * }>
     */
    private function resolveNewLineSpecs(mixed $rawNewItems): array
    {
        if (! is_array($rawNewItems) || $rawNewItems === []) {
            return [];
        }

        $rows = [];
        $productIds = [];
        $variantIds = [];

        foreach ($rawNewItems as $row) {
            if (! is_array($row)) {
                continue;
            }

            $catalogRef = trim((string) ($row['catalog_ref'] ?? ''));
            $qty = max(0, (int) ($row['qty'] ?? 0));
            $unitLabel = trim((string) ($row['unit_label'] ?? 'unidades'));

            if ($catalogRef === '' || $qty <= 0) {
                continue;
            }

            if ($unitLabel === '') {
                $unitLabel = 'unidades';
            }

            $parsedRef = $this->parseCatalogRef($catalogRef);

            if (! $parsedRef) {
                throw new DomainException('Se enviaron productos nuevos inválidos para esta cotización.');
            }

            $rows[] = [
                'type' => $parsedRef['type'],
                'id' => $parsedRef['id'],
                'qty' => $qty,
                'unit_label' => $unitLabel,
            ];

            if ($parsedRef['type'] === 'product') {
                $productIds[] = $parsedRef['id'];
            } else {
                $variantIds[] = $parsedRef['id'];
            }
        }

        if ($rows === []) {
            return [];
        }

        $products = Product::query()
            ->active()
            ->whereIn('id', array_values(array_unique($productIds)))
            ->withCount(['variants as active_variants_count' => fn ($query) => $query->where('is_active', true)])
            ->get()
            ->keyBy('id');

        $variants = ProductVariant::query()
            ->active()
            ->whereIn('id', array_values(array_unique($variantIds)))
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->with('product', 'attributeValue.attribute')
            ->get()
            ->keyBy('id');

        $specs = [];

        foreach ($rows as $row) {
            if ($row['type'] === 'product') {
                /** @var Product|null $product */
                $product = $products->get($row['id']);

                if (! $product) {
                    throw new DomainException('Uno de los productos seleccionados ya no está disponible.');
                }

                if ((int) ($product->active_variants_count ?? 0) > 0) {
                    throw new DomainException("El producto {$product->sku} requiere seleccionar una variante.");
                }

                $vat = OrderLineVat::snapshotAttributes($product);
                $specs[] = [
                    'product' => $product,
                    'variant' => null,
                    'qty' => $row['qty'],
                    'unit_label' => $row['unit_label'],
                    'product_name_snapshot' => $product->name,
                    'sku_snapshot' => $product->sku,
                    'variant_attribute_snapshot' => null,
                    'variant_value_snapshot' => null,
                    'is_vat_excluded_snapshot' => $vat['is_vat_excluded_snapshot'],
                    'vat_rate_snapshot' => $vat['vat_rate_snapshot'],
                ];

                continue;
            }

            /** @var ProductVariant|null $variant */
            $variant = $variants->get($row['id']);

            if (! $variant) {
                throw new DomainException('Una de las variantes seleccionadas ya no está disponible.');
            }

            /** @var Product|null $product */
            $product = $variant->product;

            if (! $product) {
                throw new DomainException('No fue posible resolver el producto de la variante seleccionada.');
            }

            $vat = OrderLineVat::snapshotAttributes($product);
            $specs[] = [
                'product' => $product,
                'variant' => $variant,
                'qty' => $row['qty'],
                'unit_label' => $row['unit_label'],
                'product_name_snapshot' => $product->name,
                'sku_snapshot' => $product->sku,
                'variant_attribute_snapshot' => $variant->attributeValue?->attribute?->name,
                'variant_value_snapshot' => $variant->attributeValue?->value,
                'is_vat_excluded_snapshot' => $vat['is_vat_excluded_snapshot'],
                'vat_rate_snapshot' => $vat['vat_rate_snapshot'],
            ];
        }

        return $specs;
    }

    /**
     * Lines already in the order keep the prices they were quoted with; new ones take today's.
     *
     * @param  list<array{product: Product, variant: ProductVariant|null, qty: int, unit_label: string, quoted_prices?: array{gold: string, silver: string}}>  $specs
     * @return list<array{product: Product, variant: ProductVariant|null, qty: int, unit_label: string, gold_price?: string, silver_price?: string}>
     */
    private function toCalculatorInput(array $specs): array
    {
        return array_map(fn (array $spec): array => [
            'product' => $spec['product'],
            'variant' => $spec['variant'],
            'qty' => $spec['qty'],
            'unit_label' => $spec['unit_label'],
            ...(isset($spec['quoted_prices']) ? [
                'gold_price' => $spec['quoted_prices']['gold'],
                'silver_price' => $spec['quoted_prices']['silver'],
            ] : []),
        ], $specs);
    }

    /**
     * @param  list<array<string, mixed>>  $specs
     * @return list<array<string, mixed>>
     */
    private function mapPricedLines(array $specs, OrderPricingResult $pricing): array
    {
        if ($pricing->lines->count() !== count($specs)) {
            throw new DomainException('No fue posible recalcular los precios de la cotización.');
        }

        $prepared = [];

        foreach ($pricing->lines->values() as $index => $line) {
            /** @var OrderPricingLine $line */
            $spec = $specs[$index];

            if (! isset($spec['quoted_prices']) && $line->effectiveUnitPriceCents <= 0) {
                throw new DomainException("El producto {$spec['sku_snapshot']} todavía no tiene precio publicado y no se puede agregar.");
            }

            $prepared[] = array_merge([
                'product_id' => $line->product->id,
                'product_variant_id' => $line->variant?->id,
                'product_name_snapshot' => $spec['product_name_snapshot'],
                'sku_snapshot' => $spec['sku_snapshot'],
                'variant_attribute_snapshot' => $spec['variant_attribute_snapshot'],
                'variant_value_snapshot' => $spec['variant_value_snapshot'],
                'qty' => $line->qty,
                'unit_label' => $line->unitLabel,
                'is_vat_excluded_snapshot' => $spec['is_vat_excluded_snapshot'],
                'vat_rate_snapshot' => $spec['vat_rate_snapshot'],
            ], $this->snapshotMapper->linePriceAttributes($line));
        }

        return $prepared;
    }

    /**
     * @return array{type: 'product'|'variant', id: int}|null
     */
    private function parseCatalogRef(string $catalogRef): ?array
    {
        if (! preg_match('/^(p|v):(\d+)$/', $catalogRef, $matches)) {
            return null;
        }

        return [
            'type' => $matches[1] === 'p' ? 'product' : 'variant',
            'id' => (int) $matches[2],
        ];
    }

    private function statusConsumesInventory(OrderStatus $status): bool
    {
        return $status === OrderStatus::Submitted;
    }
}
