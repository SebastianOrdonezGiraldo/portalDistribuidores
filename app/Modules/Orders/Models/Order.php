<?php

namespace App\Modules\Orders\Models;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Inventory\Models\InventoryHold;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use App\Modules\Shared\Enums\ShippingCarrier;
use Carbon\Carbon;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property OrderStatus $status
 * @property PaymentStatus $payment_status
 * @property PaymentMethod|null $payment_method
 * @property string|null $payment_receipt_path
 * @property string|null $payment_receipt_filename
 * @property Carbon|null $payment_receipt_uploaded_at
 * @property Carbon|null $payment_reservation_expires_at
 * @property Carbon|null $quote_expires_at
 * @property Carbon|null $quote_expired_at
 * @property DistributorTier|null $distributor_tier_snapshot
 * @property string|null $advisor_name_snapshot
 * @property string|null $advisor_email_snapshot
 * @property string|null $advisor_whatsapp_snapshot
 * @property float $total_amount
 * @property string|null $pdf_path
 * @property string|null $oc_number
 * @property string|null $tracking_number
 * @property string|null $shipping_carrier
 * @property Carbon $created_at
 * @property float|null $revenue
 * @property int|null $orders
 * @property float|null $total
 * @property string|null $inventory_reconciliation_status
 * @property string|null $inventory_reconciliation_error
 */
class Order extends Model
{
    use HasFactory;

    protected static function newFactory(): OrderFactory
    {
        return OrderFactory::new();
    }

    public const OC_PREFIX = 'CTC-';

    public const OC_PADDING = 6;

    /**
     * Guest access link (hash of the placing session id); never serialized.
     *
     * @var list<string>
     */
    protected $hidden = [
        'guest_session_hash',
    ];

    private const CLOSED_STATUSES = [OrderStatus::Cancelled, OrderStatus::Rejected, OrderStatus::Failed];

    protected $fillable = [
        'distributor_id',
        'user_id',
        'oc_number',
        'idempotency_key',
        'guest_session_hash',
        'contact_name',
        'contact_email',
        'company_name',
        'company_nit',
        'company_address',
        'city',
        'department',
        'phone',
        'notes',
        'approval_note',
        'status',
        'payment_status',
        'payment_method',
        'payment_receipt_path',
        'payment_receipt_filename',
        'payment_receipt_uploaded_at',
        'payment_reservation_expires_at',
        'payment_review_reminded_at',
        'quote_expires_at',
        'quote_expired_at',
        'distributor_tier_snapshot',
        'advisor_name_snapshot',
        'advisor_email_snapshot',
        'advisor_whatsapp_snapshot',
        'commerce_pricing_rule_id',
        'minimum_order_tier_snapshot',
        'minimum_order_enabled_snapshot',
        'minimum_order_amount_snapshot',
        'minimum_order_evaluated_amount',
        'minimum_order_reached',
        'minimum_order_decision_reason_snapshot',
        'gold_pricing_threshold_enabled_snapshot',
        'gold_pricing_threshold_amount_snapshot',
        'gold_pricing_threshold_basis_snapshot',
        'gold_pricing_decision_reason_snapshot',
        'gold_pricing_applied',
        'silver_candidate_total',
        'gold_candidate_total',
        'gold_savings_total',
        'tracking_number',
        'shipping_carrier',
        'total_amount',
        'pdf_path',
        'inventory_reconciliation_status',
        'inventory_reconciliation_attempted_at',
        'inventory_reconciled_at',
        'inventory_reconciliation_error',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_receipt_uploaded_at' => 'datetime',
            'payment_review_reminded_at' => 'datetime',
            'payment_reservation_expires_at' => 'datetime',
            'quote_expires_at' => 'datetime',
            'quote_expired_at' => 'datetime',
            'distributor_tier_snapshot' => DistributorTier::class,
            'minimum_order_enabled_snapshot' => 'boolean',
            'minimum_order_amount_snapshot' => 'integer',
            'minimum_order_evaluated_amount' => 'decimal:2',
            'minimum_order_reached' => 'boolean',
            'gold_pricing_threshold_enabled_snapshot' => 'boolean',
            'gold_pricing_threshold_amount_snapshot' => 'integer',
            'gold_pricing_applied' => 'boolean',
            'silver_candidate_total' => 'decimal:2',
            'gold_candidate_total' => 'decimal:2',
            'gold_savings_total' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'inventory_reconciliation_attempted_at' => 'datetime',
            'inventory_reconciled_at' => 'datetime',
        ];
    }

    public function requiresManualPayment(): bool
    {
        return $this->payment_status !== PaymentStatus::NotApplicable
            && $this->payment_method !== null;
    }

    /**
     * A cancelled or rejected order never asks for money, whatever its payment status says.
     */
    public function isClosed(): bool
    {
        return in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function acceptsPaymentReceipt(): bool
    {
        return $this->payment_status->allowsReceiptUpload() && ! $this->isClosed();
    }

    /**
     * The receipt is waiting for someone of the team to validate or reject it.
     */
    public function hasPaymentToReview(): bool
    {
        return $this->payment_status === PaymentStatus::Confirming && ! $this->isClosed();
    }

    /**
     * @param  Builder<Order>  $query
     */
    public function scopeWithPaymentToReview(Builder $query): void
    {
        $query->where('payment_status', PaymentStatus::Confirming->value)
            ->whereNotIn('status', array_column(self::CLOSED_STATUSES, 'value'));
    }

    /**
     * Quotes that still hold units and give them back before midnight.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeWithQuoteExpiringToday(Builder $query): void
    {
        $query->where('status', OrderStatus::Submitted->value)
            ->where('payment_status', PaymentStatus::NotApplicable->value)
            ->whereNull('quote_expired_at')
            ->whereBetween('quote_expires_at', [now(), now()->endOfDay()]);
    }

    /**
     * @param  Builder<Order>  $query
     */
    public function scopeWithExpiredQuote(Builder $query): void
    {
        $query->where('status', OrderStatus::Submitted->value)->whereNotNull('quote_expired_at');
    }

    /**
     * Orders that are still worth money: cancelled, rejected and failed ones are not.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeNotClosed(Builder $query): void
    {
        $query->whereNotIn('status', array_column(self::CLOSED_STATUSES, 'value'));
    }

    /**
     * Orders someone still has to attend: not closed, not delivered and not an expired quote.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeInProgress(Builder $query): void
    {
        $query->whereIn('status', [
            OrderStatus::PendingApproval->value,
            OrderStatus::Submitted->value,
            OrderStatus::Sold->value,
            OrderStatus::Dispatched->value,
            OrderStatus::Sent->value,
        ])->where(fn (Builder $query) => $query
            ->where('status', '!=', OrderStatus::Submitted->value)
            ->orWhereNull('quote_expired_at'));
    }

    /**
     * @param  Builder<Order>  $query
     */
    public function scopePaidAndNotDispatched(Builder $query): void
    {
        $query->where('status', OrderStatus::Sold->value)
            ->where('payment_status', PaymentStatus::Validated->value);
    }

    /**
     * Content type when the browser can show the stored receipt, null when it only downloads.
     */
    public function paymentReceiptPreviewType(): ?string
    {
        return match (strtolower(pathinfo((string) $this->payment_receipt_path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => null,
        };
    }

    /**
     * Reason of the last rejection, while the customer still has to fix it.
     */
    public function paymentRejectionReason(): ?string
    {
        if ($this->payment_status !== PaymentStatus::Rejected) {
            return null;
        }

        return $this->paymentReviews->firstWhere('decision', OrderPaymentReview::REJECTED)?->note;
    }

    /**
     * The customer still has to send the receipt and the reservation is alive.
     */
    public function awaitsPaymentReceipt(): bool
    {
        return $this->requiresManualPayment()
            && $this->acceptsPaymentReceipt()
            && ($this->payment_reservation_expires_at === null
                || $this->payment_reservation_expires_at->isFuture());
    }

    /**
     * The customer already paid for these products: changing them would change the amount
     * the receipt was made for.
     */
    public function paymentLocksItems(): bool
    {
        return in_array($this->payment_status, [PaymentStatus::Confirming, PaymentStatus::Validated], true);
    }

    /**
     * The quote is still registered, but its units went back to the available stock.
     */
    public function isQuoteExpired(): bool
    {
        return $this->status === OrderStatus::Submitted && $this->quote_expired_at !== null;
    }

    /**
     * The quote still holds its units, until quote_expires_at.
     */
    public function isQuoteHolding(): bool
    {
        return $this->status === OrderStatus::Submitted
            && $this->payment_status === PaymentStatus::NotApplicable
            && $this->quote_expired_at === null
            && $this->quote_expires_at !== null;
    }

    /**
     * What the status badge shows: an expired quote is still "submitted" inside.
     */
    public function displayStatus(): OrderStatus|string
    {
        return $this->isQuoteExpired() ? 'quote_expired' : $this->status;
    }

    /** Selling and dispatching both need the payment validated (quotes have no payment). */
    public function isPaymentSettled(): bool
    {
        return ! $this->payment_status->blocksDispatchUnlessOk();
    }

    public function shippingCarrierLabel(): ?string
    {
        if (! filled($this->shipping_carrier)) {
            return null;
        }

        return ShippingCarrier::tryFrom($this->shipping_carrier)?->label() ?? $this->shipping_carrier;
    }

    /** @return BelongsTo<CommercePricingRule, $this> */
    public function commercePricingRule(): BelongsTo
    {
        return $this->belongsTo(CommercePricingRule::class);
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest('created_at');
    }

    /** @return HasMany<OrderPaymentReview, $this> */
    public function paymentReviews(): HasMany
    {
        return $this->hasMany(OrderPaymentReview::class)->latest('id');
    }

    /** @return HasMany<InventoryHold, $this> */
    public function inventoryHolds(): HasMany
    {
        return $this->hasMany(InventoryHold::class);
    }

    /** @return HasMany<InventoryHold, $this> */
    public function activeInventoryHolds(): HasMany
    {
        return $this->inventoryHolds()->where('status', InventoryHold::STATUS_ACTIVE);
    }

    /** @return HasMany<PaymentUploadToken, $this> */
    public function paymentUploadTokens(): HasMany
    {
        return $this->hasMany(PaymentUploadToken::class);
    }
}
