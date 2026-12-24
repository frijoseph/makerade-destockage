<?php

namespace App\Models;

use App\OrderChannel;
use App\OrderStatus;
use App\PaymentMethod;
use App\PaymentStatus;
use App\Support\Money;
use App\Support\OrderPlacement;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\URL;

#[Fillable([
    'number', 'customer_id', 'user_id', 'status', 'payment_status', 'payment_method', 'channel',
    'subtotal', 'shipping_fee', 'discount', 'coupon_id', 'coupon_code', 'total', 'amount_paid',
    'shipping_name', 'shipping_phone', 'shipping_city', 'shipping_address', 'notes',
    'placed_at', 'paid_at', 'delivered_at', 'promotions_applied', 'shipping_fee_set_at', 'shipping_fee_set_by',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'promotions_applied' => 'array',
            'payment_status' => PaymentStatus::class,
            'payment_method' => PaymentMethod::class,
            'channel' => OrderChannel::class,
            'subtotal' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'placed_at' => 'datetime',
            'paid_at' => 'datetime',
            'delivered_at' => 'datetime',
            'shipping_fee_set_at' => 'datetime',
        ];
    }

    /**
     * Team member who last typed the delivery fee by hand on the order.
     *
     * @return BelongsTo<User, $this>
     */
    public function shippingFeeSetter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shipping_fee_set_by');
    }

    /**
     * Storefront account the order belongs to (set when the buyer was logged in, or after a claim).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Payments declared by the customer and checked by the manager.
     *
     * @return HasMany<OrderPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class)->latest('id');
    }

    /**
     * What the customer still has to pay (0 once the order is paid, cancelled or refunded).
     */
    public function amountDue(): float
    {
        if (in_array($this->payment_status, [PaymentStatus::Paid, PaymentStatus::Refunded], true) || $this->status === OrderStatus::Cancelled) {
            return 0.0;
        }

        return max(0.0, round((float) $this->total - (float) $this->amount_paid, 2));
    }

    /**
     * Mobile-money style order that still has something to pay: the customer can declare a transfer.
     */
    public function acceptsPayment(): bool
    {
        return $this->payment_method->isOnline() && $this->amountDue() > 0;
    }

    /**
     * Temporary signed link to the payment page (the order number alone never opens it).
     */
    public function payUrl(int $minutes = 180): string
    {
        return URL::temporarySignedRoute('checkout.pay', now()->addMinutes($minutes), ['order' => $this->number]);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Orders that count toward revenue (confirmed and beyond, not cancelled).
     *
     * @param  Builder<Order>  $query
     */
    public function scopeBillable(Builder $query): void
    {
        $query->whereIn('status', OrderStatus::billable());
    }

    /**
     * Next sequential order number for the current year, e.g. MK-2026-00042 (prefix set in the settings).
     */
    public static function nextNumber(): string
    {
        $prefix = static::numberPrefix();
        $last = static::query()->where('number', 'like', $prefix.'%')->orderByRaw('LENGTH(number) desc')->orderByDesc('number')->value('number');
        $sequence = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Example number shown as a hint in the tracking form.
     */
    public static function exampleNumber(): string
    {
        return static::numberPrefix().'00001';
    }

    private static function numberPrefix(): string
    {
        return mb_strtoupper((string) Setting::get('order_prefix')).'-'.now()->format('Y').'-';
    }

    /**
     * True when the delivery fee is not in the total because the city is not one of the delivery zones:
     * the team confirms the fee with the customer, so the delivery must not be shown as free.
     * A fee typed by the team (even 0) is confirmed.
     */
    public function shippingFeeToConfirm(): bool
    {
        return (float) $this->shipping_fee === 0.0
            && $this->shipping_fee_set_at === null
            && (str_contains((string) $this->notes, 'Zone hors liste') || OrderPlacement::isDeliveryFeeToConfirm($this->shipping_city));
    }

    /**
     * Delivery line shown on screens and documents: the fee, "À confirmer" or the free label.
     */
    public function shippingLabel(string $freeLabel = 'Offerte'): string
    {
        if ((float) $this->shipping_fee) {
            return Money::format($this->shipping_fee);
        }

        return $this->shippingFeeToConfirm() ? 'À confirmer' : $freeLabel;
    }

    public function itemsCount(): int
    {
        return (int) $this->items->sum('quantity');
    }
}
