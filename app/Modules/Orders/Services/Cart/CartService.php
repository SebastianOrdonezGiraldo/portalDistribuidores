<?php

namespace App\Modules\Orders\Services\Cart;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Orders\Exceptions\CheckoutCartGoneException;
use App\Modules\Orders\Models\Cart;
use App\Modules\Orders\Models\CartItem;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Pricing\OrderPricingCalculator;
use App\Modules\Orders\Pricing\OrderPricingLine;
use App\Modules\Orders\Pricing\OrderPricingResult;
use App\Modules\Orders\Pricing\SalePrice;
use App\Modules\Orders\Support\ConsumedCheckoutKeys;
use App\Modules\Orders\Support\GuestOrderAccess;
use App\Modules\Orders\Support\OrderLineVat;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * Cart facade used by catalog, checkout and order creation.
 *
 * Distributor carts are persisted by account and referenced from the current
 * session so they remain available across devices and logins. Guest/admin carts
 * retain the legacy session storage. Raw rows intentionally store identifiers
 * and quantities; prices and availability are resolved from current catalog data.
 */
class CartService
{
    private const SESSION_KEY = 'orders.cart.items';

    private const CART_REFERENCE_SESSION_KEY = 'orders.cart.id';

    /** Random identity of the current guest cart; rotated when the cart is consumed. */
    private const GUEST_CART_TOKEN_SESSION_KEY = 'orders.cart.checkout_token';

    private ?Collection $resolvedItems = null;

    /** Cart row and raw lines read together with $resolvedItems (one snapshot). */
    private ?int $resolvedCartId = null;

    private ?string $resolvedRawFingerprint = null;

    private ?OrderPricingResult $pricingResult = null;

    public function __construct(
        private readonly OrderPricingCalculator $orderPricingCalculator,
    ) {}

    /**
     * Add a product or variant line, merging with the existing session line.
     *
     * A null stock value means "unbounded/manual unknown" and does not block the
     * cart. Numeric stock is enforced before the session is updated.
     *
     * @throws DomainException when it has no price yet or the quantity exceeds known stock
     */
    public function add(Product $product, int $qty = 1, string $unitLabel = 'unidad', ?ProductVariant $variant = null): void
    {
        if (! SalePrice::isSet($variant ?? $product, Auth::user()?->distributor?->tier)) {
            throw new DomainException(SalePrice::MISSING_MESSAGE);
        }

        if ($this->usesPersistentCart()) {
            $this->addToPersistentCart($product, $qty, $unitLabel, $variant);

            return;
        }

        $items = $this->rawItems();
        $lineKey = $this->buildLineKey($product->id, $variant?->id);

        if (! isset($items[$lineKey])) {
            $items[$lineKey] = [
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'qty' => 0,
                'unit_label' => $unitLabel,
            ];
        }

        $requestedQty = max(1, (int) $items[$lineKey]['qty'] + $qty);
        $availableQty = $this->resolveStockLimit($product, $variant);

        if ($availableQty !== null && $requestedQty > $availableQty) {
            throw new DomainException($this->stockExceededMessage($availableQty));
        }

        $items[$lineKey]['qty'] = $requestedQty;
        $items[$lineKey]['unit_label'] = $unitLabel;

        Session::put(self::SESSION_KEY, $items);

        // Created by a mutation, never by a GET: concurrent checkout renders of the
        // same session must all read the same token. rawItems() already discarded
        // any tokenless (pre-deploy) lines, so a missing token means a new cart.
        if (! is_string(Session::get(self::GUEST_CART_TOKEN_SESSION_KEY))) {
            Session::put(self::GUEST_CART_TOKEN_SESSION_KEY, (string) Str::uuid());
        }

        $this->forgetResolved();
    }

    /**
     * Apply submitted quantities to existing cart lines.
     *
     * Missing line keys are ignored so stale forms cannot create new cart lines.
     * Non-positive values remove the line; positive values are stock-checked
     * against the current product/variant records before mutation.
     *
     * @param  array<int|string, mixed>  $quantities
     *
     * @throws DomainException when a positive quantity exceeds known stock
     */
    public function update(array $quantities): void
    {
        if ($this->usesPersistentCart()) {
            $cart = $this->persistentCart(create: true);

            if (! $cart) {
                return;
            }

            DB::transaction(function () use ($cart, $quantities): void {
                $lockedCart = Cart::query()->lockForUpdate()->find($cart->id);

                if (! $lockedCart) {
                    return;
                }

                $items = $this->applyQuantities($this->rawItemsForCart($lockedCart), $quantities);
                $this->replacePersistentItems($lockedCart, $items);
                $this->markCartMutated($lockedCart);
            });

            $this->forgetResolved();

            return;
        }

        $items = $this->applyQuantities($this->rawItems(), $quantities);

        Session::put(self::SESSION_KEY, $items);
        $this->forgetResolved();
    }

    /**
     * @param  array<string, array{product_id:int, variant_id:int|null, qty:int, unit_label:string}>  $items
     * @param  array<int|string, mixed>  $quantities
     * @return array<string, array{product_id:int, variant_id:int|null, qty:int, unit_label:string}>
     */
    private function applyQuantities(array $items, array $quantities): array
    {
        $requestedLineKeys = collect($quantities)
            ->keys()
            ->map(fn ($lineKey) => (string) $lineKey)
            ->filter(fn (string $lineKey) => array_key_exists($lineKey, $items))
            ->values();

        if ($requestedLineKeys->isNotEmpty()) {
            $requestedItems = $requestedLineKeys
                ->mapWithKeys(fn (string $lineKey) => [$lineKey => $items[$lineKey]]);

            $productIds = $requestedItems
                ->pluck('product_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn (int $id) => $id > 0)
                ->unique()
                ->values()
                ->all();

            $variantIds = $requestedItems
                ->pluck('variant_id')
                ->filter(fn ($id) => $id !== null)
                ->map(fn ($id) => (int) $id)
                ->filter(fn (int $id) => $id > 0)
                ->unique()
                ->values()
                ->all();

            $products = $productIds === []
                ? collect()
                : Product::query()->whereIn('id', $productIds)->get()->keyBy('id');

            $variants = $variantIds === []
                ? collect()
                : ProductVariant::query()->whereIn('id', $variantIds)->get()->keyBy('id');

            foreach ($requestedItems as $lineKey => $item) {
                $value = (int) ($quantities[$lineKey] ?? 0);

                if ($value <= 0) {
                    continue;
                }

                $stockLimit = $this->resolveStockLimitForLineItem($item, $products, $variants);

                if ($stockLimit !== null && $value > $stockLimit) {
                    throw new DomainException($this->stockExceededMessage($stockLimit));
                }
            }
        }

        foreach ($quantities as $lineKey => $qty) {
            $key = (string) $lineKey;

            if (! array_key_exists($key, $items)) {
                continue;
            }

            $value = (int) $qty;

            if ($value <= 0) {
                unset($items[$key]);
                continue;
            }

            $items[$key]['qty'] = $value;
        }

        return $items;
    }

    public function remove(string $lineKey): void
    {
        if ($this->usesPersistentCart()) {
            $cart = $this->persistentCart();

            if ($cart) {
                DB::transaction(function () use ($cart, $lineKey): void {
                    $lockedCart = Cart::query()->lockForUpdate()->find($cart->id);

                    if (! $lockedCart) {
                        return;
                    }

                    $deleted = $lockedCart->items()->where('line_key', $lineKey)->delete();

                    if ($deleted > 0) {
                        $this->markCartMutated($lockedCart);
                    }
                });
            }

            $this->forgetResolved();

            return;
        }

        $items = $this->rawItems();
        unset($items[$lineKey]);
        Session::put(self::SESSION_KEY, $items);
        $this->forgetResolved();
    }

    public function clear(): void
    {
        if ($this->usesPersistentCart()) {
            $cart = $this->persistentCart();
            $cart?->delete();
            Session::forget(self::CART_REFERENCE_SESSION_KEY);
        }

        Session::forget(self::SESSION_KEY);
        Session::forget(self::GUEST_CART_TOKEN_SESSION_KEY);
        $this->forgetResolved();
    }

    /**
     * Idempotency identity of the cart instance being checked out.
     *
     * It is shared by every tab or device that renders checkout for the same cart
     * and changes once the cart is consumed: a distributor cart row is deleted
     * (its id is never reused) and the guest token is rotated by clear(). Stored
     * on orders.idempotency_key (UNIQUE), it lets one cart become one order.
     */
    public function checkoutKey(): ?string
    {
        // items() takes the snapshot: identity and lines come from the same read.
        if ($this->items()->isEmpty()) {
            return null;
        }

        if ($this->usesPersistentCart()) {
            return $this->resolvedCartId !== null ? 'cart-'.$this->resolvedCartId : null;
        }

        return $this->guestKey();
    }

    /**
     * Step 1 of consuming the database cart, first statement of the order
     * transaction: lock the exact cart row checkout read (the same row lock every
     * cart mutation takes) and verify its lines are the snapshot's. Holding this
     * lock blocks add/update/remove until the order commits.
     *
     * Lock order (documented in the Orders README): carts row → products/variants
     * (HOLDs, FK checks) → cart_items (deleted last by deleteCheckedOutCart()).
     * Catalog deletes take products/variants → cart_items (cascade) and cart
     * mutations take carts → cart_items, so no cycle exists.
     *
     * @throws CheckoutCartGoneException when that cart no longer exists
     * @throws DomainException when its lines changed since the snapshot
     */
    public function lockCheckedOutCart(): void
    {
        $user = Auth::user();
        $cart = $this->resolvedCartId !== null && $user !== null
            ? Cart::query()->whereKey($this->resolvedCartId)->where('user_id', $user->id)->lockForUpdate()->first()
            : null;

        if ($cart === null) {
            throw new CheckoutCartGoneException;
        }

        if ($this->rawFingerprint($this->rawItemsForCart($cart)) !== $this->resolvedRawFingerprint) {
            throw new DomainException('Tu carrito cambió mientras se confirmaba el pedido. Revisa el checkout e intenta de nuevo.');
        }
    }

    /**
     * Step 2, last statement of the order transaction: delete the exact cart row
     * locked by lockCheckedOutCart() (its lines cascade). Never a lookup by user,
     * so a new cart of another device is never touched.
     */
    public function deleteCheckedOutCart(): void
    {
        if ($this->resolvedCartId !== null) {
            Cart::query()->whereKey($this->resolvedCartId)->delete();
        }

        Session::forget(self::CART_REFERENCE_SESSION_KEY);
        Session::forget(self::SESSION_KEY);
        $this->forgetResolved();
    }

    /**
     * Hash of the guest session, persisted on guest orders as their access link.
     */
    public function guestSessionHash(): ?string
    {
        return Auth::check() ? null : GuestOrderAccess::hashFor(Session::getId());
    }

    /**
     * Fingerprint of the resolved lines and their prices, to detect a cart that no longer
     * matches what checkout showed.
     */
    public function fingerprint(): string
    {
        return $this->hashLines($this->items()
            ->map(fn (array $line): array => [
                (int) $line['product']->id,
                $line['variant']?->id !== null ? (int) $line['variant']->id : null,
                (int) $line['qty'],
                (string) $line['unit_label'],
                (int) round($line['unit_price'] * 100),
            ])
            ->all());
    }

    /**
     * Whether the cart lives in the database (distributors) and can therefore be
     * consumed inside the order transaction.
     */
    public function isPersistent(): bool
    {
        return $this->usesPersistentCart();
    }

    /**
     * Resolve the session cart into display/order-ready rows.
     *
     * Stale rows for inactive products, mismatched variants or configurable
     * products without a chosen variant are filtered out instead of being
     * repaired here. Checkout and order creation consume this resolved shape.
     * Effective prices come from OrderPricingCalculator (gold threshold + minimums).
     *
     * @return Collection<int, array{
     *   line_key: string,
     *   product: Product,
     *   variant: ProductVariant|null,
     *   variant_label: string|null,
     *   qty: int,
     *   unit_label: string,
     *   tier: DistributorTier,
     *   base_unit_price: float,
     *   silver_unit_price: float,
     *   unit_price: float,
     *   unit_savings: float,
     *   vat_label: string,
     *   is_vat_excluded: bool,
     *   subtotal: float,
     *   line_savings: float,
     *   available_qty: int|null
     * }>
     */
    public function items(): Collection
    {
        if ($this->resolvedItems !== null) {
            return $this->resolvedItems;
        }

        $raw = $this->readSnapshot();

        if ($raw === []) {
            $this->resolvedItems = collect();
            $this->pricingResult = null;

            return $this->resolvedItems;
        }

        $ids = collect($raw)
            ->map(fn (array $item) => (int) ($item['product_id'] ?? 0))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            $this->resolvedItems = collect();
            $this->pricingResult = null;

            return $this->resolvedItems;
        }

        $products = Product::active()
            ->whereIn('id', $ids)
            ->with([
                'primaryPhoto',
                'photos',
                'variants' => fn ($query) => $query
                    ->active()
                    ->with('attributeValue.attribute'),
            ])
            ->get()
            ->keyBy('id');

        $variants = $products->flatMap->variants->keyBy('id');
        $user = Auth::user();
        $distributorTier = $user?->distributor?->tier;
        $displayTier = $distributorTier ?? DistributorTier::Silver;

        $calculatorInput = [];
        $metaByIndex = [];

        foreach ($raw as $lineKey => $item) {
            $product = $products->get((int) $item['product_id']);

            if (! $product) {
                continue;
            }

            $variantId = isset($item['variant_id']) ? (int) $item['variant_id'] : null;
            $variant = null;

            if ($variantId !== null) {
                $variant = $variants->get($variantId);

                if (! $variant || (int) $variant->product_id !== (int) $product->id) {
                    continue;
                }
            } elseif ($product->hasConfigurableVariants()) {
                continue;
            }

            // Added before the price was removed: listed in unavailableLines().
            if (! SalePrice::isSet($variant ?? $product, $distributorTier)) {
                continue;
            }

            $metaByIndex[] = [
                'line_key' => (string) $lineKey,
                'unit_label' => $item['unit_label'] ?? 'unidades',
                'available_qty' => $this->resolveStockLimit($product, $variant),
            ];
            $calculatorInput[] = [
                'product' => $product,
                'variant' => $variant,
                'qty' => (int) $item['qty'],
                'unit_label' => $item['unit_label'] ?? 'unidades',
            ];
        }

        if ($calculatorInput === []) {
            $this->resolvedItems = collect();
            $this->pricingResult = null;

            return $this->resolvedItems;
        }

        $this->pricingResult = $this->orderPricingCalculator->calculate($distributorTier, $calculatorInput);

        $this->resolvedItems = $this->pricingResult->lines
            ->values()
            ->map(function (OrderPricingLine $line, int $index) use ($metaByIndex, $displayTier) {
                $meta = $metaByIndex[$index];
                $product = $line->product;
                $variant = $line->variant;
                $attributeName = $variant?->attributeValue?->attribute?->name;
                $valueName = $variant?->attributeValue?->value;
                $variantLabel = ($attributeName && $valueName)
                    ? $attributeName.': '.$valueName
                    : $valueName;
                $isVatExcluded = (bool) $product->is_vat_excluded;
                $unitPrice = (float) $line->effectiveUnitPriceDecimal();
                $unitSavings = (float) $line->unitSavingsDecimal();

                return [
                    'line_key' => $meta['line_key'],
                    'product' => $product,
                    'variant' => $variant,
                    'variant_label' => $variantLabel,
                    'qty' => $line->qty,
                    'unit_label' => $line->unitLabel,
                    'tier' => $displayTier,
                    'base_unit_price' => (float) $line->goldUnitPriceDecimal(),
                    'silver_unit_price' => (float) $line->silverUnitPriceDecimal(),
                    'unit_price' => $unitPrice,
                    'unit_savings' => $unitSavings,
                    'vat_label' => OrderLineVat::label($isVatExcluded),
                    'is_vat_excluded' => $isVatExcluded,
                    'subtotal' => (float) $line->effectiveSubtotalDecimal(),
                    'line_savings' => (float) $line->lineSavingsDecimal(),
                    'available_qty' => $meta['available_qty'],
                ];
            });

        return $this->resolvedItems;
    }

    /**
     * Saved lines items() leaves out: the product or variant left the catalog or has no price.
     *
     * @return Collection<int, array{line_key:string, name:string, sku:string, qty:int, needs_quote:bool}>
     */
    public function unavailableLines(): Collection
    {
        $missing = collect($this->rawItems())->except($this->items()->pluck('line_key')->all());

        if ($missing->isEmpty()) {
            return collect();
        }

        $products = Product::query()->whereIn('id', $missing->pluck('product_id'))
            ->get(['id', 'name', 'sku', 'price', 'silver_price', 'is_active'])->keyBy('id');
        $tier = Auth::user()?->distributor?->tier;

        return $missing
            ->map(fn (array $item, string $lineKey): array => [
                'line_key' => $lineKey,
                'name' => (string) ($products->get($item['product_id'])->name ?? 'Producto retirado'),
                'sku' => (string) ($products->get($item['product_id'])->sku ?? '—'),
                'qty' => (int) $item['qty'],
                'needs_quote' => $item['variant_id'] === null
                    && ($product = $products->get($item['product_id'])) instanceof Product
                    && $product->is_active
                    && ! SalePrice::isSet($product, $tier),
            ])
            ->values();
    }

    public function pricingResult(): ?OrderPricingResult
    {
        $this->items();

        return $this->pricingResult;
    }

    public function total(): float
    {
        $pricing = $this->pricingResult();

        if ($pricing !== null) {
            return (float) $pricing->effectiveTotalDecimal();
        }

        return (float) $this->items()->sum('subtotal');
    }

    private function forgetResolved(): void
    {
        $this->resolvedItems = null;
        $this->pricingResult = null;
        $this->resolvedCartId = null;
        $this->resolvedRawFingerprint = null;
    }

    /**
     * Read the raw lines and, for database carts, remember which row they came from.
     *
     * @return array<string, array{product_id:int, variant_id:int|null, qty:int, unit_label:string}>
     */
    private function readSnapshot(): array
    {
        if ($this->usesPersistentCart()) {
            $cart = $this->persistentCart();
            $raw = $cart ? $this->rawItemsForCart($cart) : [];
            $this->resolvedCartId = $cart?->id;
        } else {
            $raw = $this->guestRawItems();
            $this->resolvedCartId = null;
        }

        $this->resolvedRawFingerprint = $this->rawFingerprint($raw);

        return $raw;
    }

    /**
     * @param  array<string, array{product_id:int, variant_id:int|null, qty:int, unit_label:string}>  $raw
     */
    private function rawFingerprint(array $raw): string
    {
        return $this->hashLines(collect($raw)
            ->map(fn (array $item): array => [
                (int) $item['product_id'],
                isset($item['variant_id']) ? (int) $item['variant_id'] : null,
                (int) $item['qty'],
                (string) ($item['unit_label'] ?? ''),
            ])
            ->all());
    }

    /**
     * Unambiguous hash of cart lines: structured JSON (no separator that a
     * user-controlled unit_label could forge), order-independent.
     *
     * @param  array<int|string, array{0:int, 1:int|null, 2:int, 3:string}>  $lines
     */
    private function hashLines(array $lines): string
    {
        $lines = array_values($lines);
        usort($lines, fn (array $a, array $b): int => [$a[0], $a[1] ?? 0, $a[3], $a[2]] <=> [$b[0], $b[1] ?? 0, $b[3], $b[2]]);

        return hash('sha256', (string) json_encode($lines, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Session cart lines without a token predate this release (or were written
     * back by a stale request): they have no identity to deduplicate on, so they
     * are discarded with a notice rather than risk ordering them twice. Also
     * called before session transitions (login) that would carry them over.
     */
    public function discardUnidentifiedSessionCart(): void
    {
        $raw = Session::get(self::SESSION_KEY, []);
        $token = Session::get(self::GUEST_CART_TOKEN_SESSION_KEY);

        if (! is_array($raw) || $raw === [] || (is_string($token) && $token !== '')) {
            return;
        }

        Session::forget(self::SESSION_KEY);
        Session::forget(self::GUEST_CART_TOKEN_SESSION_KEY);
        Session::flash('warning', 'Actualizamos el carrito y tuvimos que vaciar el tuyo. Agrega de nuevo los productos, por favor.');
        $this->forgetResolved();
    }

    private function guestKey(): ?string
    {
        $token = Session::get(self::GUEST_CART_TOKEN_SESSION_KEY);

        return is_string($token) && $token !== '' ? 'guest-'.$token : null;
    }

    /**
     * Session cart lines, dropping a copy that was already turned into an order.
     *
     * A late session write (a slow concurrent request that loaded the session
     * before checkout) can restore lines whose key is already on an order. Those
     * lines, and lines without any token, are discarded instead of being ordered
     * again or replaying that order.
     *
     * @return array<string, array{product_id:int, variant_id:int|null, qty:int, unit_label:string}>
     */
    private function guestRawItems(): array
    {
        $raw = Session::get(self::SESSION_KEY, []);

        if (! is_array($raw) || $raw === []) {
            return [];
        }

        $key = $this->guestKey();

        if ($key === null) {
            $this->discardUnidentifiedSessionCart();

            return [];
        }

        if (ConsumedCheckoutKeys::isConsumed($key)) {
            Session::forget(self::SESSION_KEY);
            Session::forget(self::GUEST_CART_TOKEN_SESSION_KEY);
            Session::flash('warning', 'Ese carrito ya se convirtió en un pedido. Puedes verlo en la confirmación que recibiste.');

            return [];
        }

        return $raw;
    }

    public function count(): int
    {
        $totalQty = (int) $this->items()->sum(fn (array $item) => (int) $item['qty']);

        return max(0, $totalQty);
    }

    public function sessionCount(): int
    {
        $totalQty = 0;

        foreach ($this->rawItems() as $item) {
            $qty = isset($item['qty']) ? (int) $item['qty'] : 0;

            if ($qty > 0) {
                $totalQty += $qty;
            }
        }

        return max(0, $totalQty);
    }

    /**
     * @return array<string, array{product_id:int, variant_id:int|null, qty:int, unit_label:string}>
     */
    private function rawItems(): array
    {
        if ($this->usesPersistentCart()) {
            $cart = $this->persistentCart();

            return $cart ? $this->rawItemsForCart($cart) : [];
        }

        return $this->guestRawItems();
    }

    /**
     * @return array<string, array{product_id:int, variant_id:int|null, qty:int, unit_label:string}>
     */
    private function rawItemsForCart(Cart $cart): array
    {
        // PostgreSQL returns updated rows last: without an order, lines would jump around.
        return $cart->items()
            ->orderBy('id')
            ->get(['line_key', 'product_id', 'product_variant_id', 'qty', 'unit_label'])
            ->mapWithKeys(fn (CartItem $item): array => [
                $item->line_key => [
                    'product_id' => (int) $item->product_id,
                    'variant_id' => $item->product_variant_id !== null ? (int) $item->product_variant_id : null,
                    'qty' => (int) $item->qty,
                    'unit_label' => $item->unit_label,
                ],
            ])
            ->all();
    }

    private function usesPersistentCart(): bool
    {
        return Auth::user()?->isDistributor() === true;
    }

    private function persistentCart(bool $create = false): ?Cart
    {
        $user = Auth::user();

        if (! $user?->isDistributor()) {
            return null;
        }

        $reference = (int) Session::get(self::CART_REFERENCE_SESSION_KEY, 0);
        $cart = $reference > 0
            ? Cart::query()->whereKey($reference)->where('user_id', $user->id)->first()
            : null;

        $cart ??= Cart::query()->where('user_id', $user->id)->first();

        if ($cart?->hasExpired()) {
            $cart->delete();
            Session::forget(self::CART_REFERENCE_SESSION_KEY);
            $cart = null;
        }

        if (! $cart && $create) {
            $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);
        }

        if ($cart) {
            Session::put(self::CART_REFERENCE_SESSION_KEY, $cart->id);
        }

        return $cart;
    }

    private function addToPersistentCart(Product $product, int $qty, string $unitLabel, ?ProductVariant $variant): void
    {
        $cart = $this->persistentCart(create: true);

        if (! $cart) {
            return;
        }

        DB::transaction(function () use ($cart, $product, $qty, $unitLabel, $variant): void {
            $lockedCart = Cart::query()->lockForUpdate()->findOrFail($cart->id);
            $lineKey = $this->buildLineKey($product->id, $variant?->id);
            $item = $lockedCart->items()->where('line_key', $lineKey)->first();
            $requestedQty = max(1, (int) ($item?->qty ?? 0) + $qty);
            $availableQty = $this->resolveStockLimit($product, $variant);

            if ($availableQty !== null && $requestedQty > $availableQty) {
                throw new DomainException($this->stockExceededMessage($availableQty));
            }

            $lockedCart->items()->updateOrCreate(
                ['line_key' => $lineKey],
                [
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'qty' => $requestedQty,
                    'unit_label' => $unitLabel,
                ],
            );
            $this->markCartMutated($lockedCart);
        });

        Session::forget(self::SESSION_KEY);
        $this->forgetResolved();
    }

    /**
     * @param  array<string, array{product_id:int, variant_id:int|null, qty:int, unit_label:string}>  $items
     */
    private function replacePersistentItems(Cart $cart, array $items): void
    {
        $lineKeys = array_keys($items);

        if ($lineKeys === []) {
            $cart->items()->delete();
        } else {
            $cart->items()->whereNotIn('line_key', $lineKeys)->delete();
        }

        foreach ($items as $lineKey => $item) {
            $cart->items()->updateOrCreate(
                ['line_key' => $lineKey],
                [
                    'product_id' => $item['product_id'],
                    'product_variant_id' => $item['variant_id'],
                    'qty' => $item['qty'],
                    'unit_label' => $item['unit_label'],
                ],
            );
        }
    }

    private function markCartMutated(Cart $cart): void
    {
        $timestamp = now();

        DB::table('carts')->where('id', $cart->id)->update([
            'reminder_sent_at' => null,
            'updated_at' => $timestamp,
        ]);

        $cart->reminder_sent_at = null;
        $cart->updated_at = $timestamp;
    }

    private function buildLineKey(int $productId, ?int $variantId): string
    {
        return $productId.'-'.($variantId ?? 0);
    }

    private function resolveStockLimit(?Product $product, ?ProductVariant $variant): ?int
    {
        if ($variant instanceof ProductVariant) {
            return $this->normalizeStockLimit($variant->available_stock);
        }

        return $this->normalizeStockLimit($product?->available_stock);
    }

    /**
     * Resolve stock for a raw cart line using already-loaded products/variants.
     *
     * Returning null is deliberate for missing or mismatched records because the
     * caller is only validating quantities for known lines; final item
     * resolution filters invalid rows.
     *
     * @param  array<string, mixed>  $item
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, ProductVariant>  $variants
     */
    private function resolveStockLimitForLineItem(array $item, Collection $products, Collection $variants): ?int
    {
        $productId = (int) ($item['product_id'] ?? 0);
        $variantId = isset($item['variant_id']) ? (int) $item['variant_id'] : null;

        $product = $products->get($productId);
        $variant = $variantId !== null ? $variants->get($variantId) : null;

        if ($variant instanceof ProductVariant && (int) $variant->product_id !== $productId) {
            return null;
        }

        return $this->resolveStockLimit($product, $variant);
    }

    private function normalizeStockLimit(mixed $stock): ?int
    {
        if (! is_numeric($stock)) {
            return null;
        }

        return max(0, (int) floor((float) $stock));
    }

    private function stockExceededMessage(int $stockLimit): string
    {
        $unitWord = $stockLimit === 1 ? 'unidad' : 'unidades';

        return "Solo hay {$stockLimit} {$unitWord} disponibles para este producto.";
    }
}
