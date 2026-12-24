<?php

namespace App\Support;

use App\Models\AbandonedCart;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\OrderChannel;
use App\OrderStatus;
use App\PaymentMethod;
use App\PaymentStatus;
use App\StockMovementType;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates orders from a cart and keeps stock in sync when their status changes.
 * Prices always come from the database, never from the browser.
 */
class OrderPlacement
{
    /**
     * @param  array{name: string, phone: string, email?: string|null, city?: string|null, address?: string|null}  $customer
     * @param  array<int|string, int>  $lines  « productId » or « productId:variantId » => quantity
     *
     * @throws DomainException when the cart is empty or a product is unavailable
     */
    public static function place(
        array $customer,
        array $lines,
        OrderChannel $channel = OrderChannel::Web,
        PaymentMethod $paymentMethod = PaymentMethod::CashOnDelivery,
        ?string $notes = null,
        ?User $placedBy = null,
        float $discount = 0,
        ?string $couponCode = null,
        ?User $account = null,
    ): Order {
        $lines = array_filter(array_map('intval', $lines), fn (int $quantity): bool => $quantity > 0);

        if ($lines === []) {
            throw new DomainException('Le panier est vide.');
        }

        $attempt = 0;

        // two orders placed at the very same moment can pick the same number: the loser starts again with the next one
        while (true) {
            try {
                return static::placeOnce($customer, $lines, $channel, $paymentMethod, $notes, $placedBy, $discount, $couponCode, $account);
            } catch (UniqueConstraintViolationException $exception) {
                if (++$attempt >= 5 || ! str_contains($exception->getMessage(), 'number')) {
                    throw $exception;
                }

                usleep(random_int(20_000, 120_000));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $customer
     * @param  array<int|string, int>  $lines
     */
    private static function placeOnce(array $customer, array $lines, OrderChannel $channel, PaymentMethod $paymentMethod, ?string $notes, ?User $placedBy, float $discount, ?string $couponCode, ?User $account): Order
    {
        return DB::transaction(function () use ($customer, $lines, $channel, $paymentMethod, $notes, $placedBy, $discount, $couponCode, $account): Order {
            $resolved = static::resolveLines($lines, $channel !== OrderChannel::Web);

            $buyer = Customer::query()->firstOrNew(['phone' => Customer::normalizePhone($customer['phone'], $customer['phone_country'] ?? null)]);

            // The phone number is not verified: an order must not rewrite the profile of a customer who belongs
            // to another account (name, e-mail, address). The delivery details of the order itself are kept on the order.
            $ownedByOther = $buyer->exists && $buyer->user_id !== null && $buyer->user_id !== $account?->id;

            if (! $ownedByOther) {
                $buyer->fill(array_filter([
                    'name' => $customer['name'],
                    'email' => $customer['email'] ?? null,
                    'city' => $customer['city'] ?? null,
                    'address' => $customer['address'] ?? null,
                ], fn ($value): bool => $value !== null && $value !== ''))->save();
            }

            AbandonedCart::query()->where('customer_id', $buyer->id)->orWhere('phone', $buyer->phone)->delete();

            if ($account) {
                AccountLinker::linkIfSafe($account, $buyer);
            }

            $subtotal = array_sum(array_map(fn (array $line): float => $line['unit_price'] * $line['quantity'], $resolved));

            $city = $customer['city'] ?? $buyer->city;
            $advantages = static::advantages($resolved, $channel === OrderChannel::Web);
            ['deal' => $deal, 'offers' => $offers] = $advantages;
            $hasPack = array_filter($resolved, fn (array $line): bool => ! empty($line['pack'])) !== [];
            $promotion = $channel === OrderChannel::Web
                ? Promotions::resolveWithOffers($advantages['code_base'], $offers['amount'], $hasPack, $couponCode, $buyer->phone)
                : ['coupon' => null, 'discount' => 0.0, 'free_shipping' => false];
            $coupon = $promotion['coupon'] ? static::consumeCoupon($promotion['coupon'], $subtotal, $buyer->phone) : null;

            $shippingFee = $promotion['free_shipping'] || $deal['free_shipping'] ? 0.0 : static::shippingFeeFor($subtotal, $city);
            $discount = min(max($discount, 0) + ($coupon ? $promotion['discount'] : 0.0) + $offers['amount'] + $deal['amount'], $subtotal);
            array_push($resolved, ...$deal['gifts']);

            $order = Order::query()->create([
                'number' => Order::nextNumber(),
                'customer_id' => $buyer->id,
                'user_id' => $account?->id,
                'status' => OrderStatus::Pending,
                'payment_status' => PaymentStatus::Unpaid,
                'payment_method' => $paymentMethod,
                'channel' => $channel,
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'discount' => $discount,
                'promotions_applied' => $deal['applied'] !== [] ? $deal['applied'] : null,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $coupon?->code,
                'total' => $subtotal + $shippingFee - $discount,
                'shipping_name' => $customer['name'] ?? $buyer->name,
                'shipping_phone' => $buyer->phone,
                'shipping_city' => $city,
                'shipping_address' => $customer['address'] ?? $buyer->address,
                'notes' => static::isDeliveryFeeToConfirm($city)
                    ? trim('[Zone hors liste : frais de livraison à confirmer au client avant l’envoi, non inclus dans le total.] '.(string) $notes)
                    : $notes,
                'placed_at' => now(),
            ]);

            foreach ($resolved as $line) {
                ['product' => $product, 'variant' => $variant, 'quantity' => $quantity] = $line;

                $order->items()->create([
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'variant_name' => $variant?->name,
                    'product_name' => trim($product->name.' — '.$product->variant, ' —').($variant ? " ({$variant->name})" : '').(! empty($line['pack']) ? " [Pack « {$line['pack']} »]" : '').(! empty($line['bonus']) ? " [Offert — {$line['bonus']}]" : ''),
                    'sku' => $variant?->sku ?: $product->sku,
                    'unit_price' => $line['unit_price'],
                    'quantity' => $quantity,
                    'line_total' => $line['unit_price'] * $quantity,
                ]);

            }

            // stock rows are always locked in the same order (product, then option) so two carts crossing each other cannot deadlock
            $moves = $resolved;
            usort($moves, fn (array $a, array $b): int => [$a['product']->id, $a['variant']?->id ?? 0] <=> [$b['product']->id, $b['variant']?->id ?? 0]);

            foreach (Inventory::tracking() ? $moves : [] as $line) {
                Inventory::move($line['product'], StockMovementType::Sale, -$line['quantity'], "Commande {$order->number}", $order, $placedBy, $line['variant']);
            }

            return $order->load('items', 'customer');
        });
    }

    /**
     * Quantity and gift promotions, event offers and the amount a promo code may still discount, for resolved lines.
     * A product that got a promotion advantage does not also count for an event offer.
     *
     * @param  list<array<string, mixed>>  $resolved
     * @return array{deal: array<string, mixed>, offers: array{amount: float, applied?: list<array<string, mixed>>}, code_base: float}
     */
    public static function advantages(array $resolved, bool $web = true): array
    {
        $subtotal = array_sum(array_map(fn (array $line): float => $line['unit_price'] * $line['quantity'], $resolved));

        if (! $web) {
            return ['deal' => ['amount' => 0.0, 'applied' => [], 'gifts' => [], 'free_shipping' => false, 'hints' => []], 'offers' => ['amount' => 0.0, 'applied' => []], 'code_base' => $subtotal];
        }

        $deal = ProductPromotions::evaluate($resolved);
        $others = array_values(array_filter($resolved, fn (array $line): bool => ! in_array($line['product']->slug, $deal['slugs'], true)));
        $unpromoted = array_values(array_filter($resolved, fn (array $line): bool => ! in_array($line['product']->slug, $deal['excluded'] ?? [], true)));

        return [
            'deal' => $deal,
            'offers' => EventOffers::discountFor($others),
            'code_base' => max(0.0, $subtotal - ($deal['code_reduction'] ?? 0.0) - Promotions::reducedAmount($unpromoted)),
        ];
    }

    /**
     * Turns cart keys (« 12 » or « 12:5 ») into products, variants and server-side prices.
     *
     * @param  array<int|string, int>  $lines
     * @return list<array{product: Product, variant: ProductVariant|null, quantity: int, unit_price: float}>
     *
     * @throws DomainException when a product or an option is unavailable or an option is missing
     */
    public static function resolveLines(array $lines, bool $allowPackOnly = false): array
    {
        $parsed = [];
        $packs = [];
        foreach ($lines as $key => $quantity) {
            if (str_starts_with((string) $key, 'pack:')) {
                $packs[substr((string) $key, 5)] = ($packs[substr((string) $key, 5)] ?? 0) + (int) $quantity;

                continue;
            }

            [$productId, $variantId] = array_pad(explode(':', (string) $key, 2), 2, null);
            $slot = (int) $productId.':'.(int) $variantId;
            $parsed[$slot] = ['product' => (int) $productId, 'variant' => $variantId !== null ? (int) $variantId : null, 'quantity' => ($parsed[$slot]['quantity'] ?? 0) + (int) $quantity];
        }

        $products = Product::query()->active()->with('variants')->whereIn('id', array_unique(array_column($parsed, 'product')))->get()->keyBy('id');
        $resolved = [];

        foreach ($parsed as $line) {
            $product = $products[$line['product']] ?? throw new DomainException('Un des produits du panier n’est plus disponible.');

            if ($product->pack_only && ! $allowPackOnly) {
                throw new DomainException("« {$product->name} » n’est vendu qu’en pack.");
            }

            $activeVariants = $product->variants->where('is_active', true);
            $variant = null;

            if ($line['variant'] !== null) {
                $variant = $activeVariants->firstWhere('id', $line['variant']) ?? throw new DomainException("Une option de « {$product->name} » n’est plus disponible.");
            } elseif ($activeVariants->isNotEmpty()) {
                throw new DomainException("Choisissez une option pour « {$product->name} ».");
            }

            $resolved[] = [
                'product' => $product,
                'variant' => $variant,
                'quantity' => $line['quantity'],
                'unit_price' => $variant ? $variant->setRelation('product', $product)->effectivePrice() : (float) $product->price,
            ];
        }

        foreach ($packs as $offerId => $times) {
            array_push($resolved, ...EventOffers::packLines((string) $offerId, $times));
        }

        return $resolved;
    }

    /**
     * Shipping fee for a subtotal: the city's delivery zone if there is one, the shop defaults otherwise.
     */
    public static function shippingFeeFor(float $subtotal, ?string $city = null): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }

        if (static::isDeliveryFeeToConfirm($city)) {
            return 0.0;
        }

        $zone = DeliveryZone::forCity($city);
        $threshold = (float) ($zone?->free_threshold ?? Setting::get('free_shipping_threshold', 0));
        $fee = (float) ($zone?->fee ?? Setting::get('shipping_fee', 0));

        return $threshold > 0 && $subtotal >= $threshold ? 0.0 : $fee;
    }

    /**
     * True when delivery zones are configured but the typed city matches none: the team confirms the fee with the customer.
     */
    public static function isDeliveryFeeToConfirm(?string $city): bool
    {
        return trim((string) $city) !== ''
            && DeliveryZone::query()->active()->exists()
            && DeliveryZone::forCity($city) === null;
    }

    /**
     * Counts a use of the coupon under a row lock so the usage limit can never be exceeded by parallel orders.
     *
     * @throws DomainException when the coupon was used up in the meantime
     */
    private static function consumeCoupon(Coupon $coupon, float $subtotal, string $phone): Coupon
    {
        $locked = Coupon::query()->lockForUpdate()->findOrFail($coupon->id);
        Promotions::assertUsable($locked, $subtotal, $phone);
        $locked->increment('used_count');

        return $locked;
    }

    /**
     * Changes the order status, putting stock back on cancellation and taking it again on reactivation.
     *
     * @throws DomainException when reactivating an order whose stock is no longer available
     */
    public static function changeStatus(Order $order, OrderStatus $status, ?User $user = null): Order
    {
        $fresh = DB::transaction(function () use ($order, $status, $user): Order {
            // the order is read again under a lock: a double click or two admins at once cannot put the stock back twice
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status === $status) {
                return $locked;
            }

            $wasHolding = $locked->status->holdsStock();
            $willHold = $status->holdsStock();

            if ($wasHolding !== $willHold) {
                $items = $locked->items()->with(['product', 'variant'])->get()->sortBy(fn ($item): array => [$item->product_id ?? 0, $item->variant_id ?? 0]);

                foreach ($items as $item) {
                    if (! $item->product || ! Inventory::tracking()) {
                        continue;
                    }

                    $willHold
                        ? Inventory::move($item->product, StockMovementType::Sale, -$item->quantity, "Réactivation {$locked->number}", $locked, $user, $item->variant)
                        : Inventory::move($item->product, StockMovementType::Return, $item->quantity, "Annulation {$locked->number}", $locked, $user, $item->variant);
                }

                // a cancelled order gives its coupon use back (a limited or personal code can be used again), a reactivated one takes it again
                if ($locked->coupon_id && ($coupon = Coupon::query()->lockForUpdate()->find($locked->coupon_id))) {
                    $willHold ? $coupon->increment('used_count') : $coupon->update(['used_count' => max(0, $coupon->used_count - 1)]);
                }
            }

            $locked->status = $status;

            if ($status === OrderStatus::Delivered && ! $locked->delivered_at) {
                $locked->delivered_at = now();
            }

            $locked->save();

            return $locked;
        });

        return $order->setRawAttributes($fresh->getAttributes(), true);
    }

    /**
     * Delivery fee typed by the team after the order was placed: the total follows, and so does the payment state
     * when money was already received. The « fee to confirm » note is removed since it is printed on the documents.
     *
     * @throws DomainException when the order is cancelled
     */
    public static function changeShippingFee(Order $order, float $fee, ?User $user = null): Order
    {
        $fresh = DB::transaction(function () use ($order, $fee, $user): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status === OrderStatus::Cancelled) {
                throw new DomainException('Cette commande est annulée : ses frais de livraison ne se modifient plus.');
            }

            $locked->shipping_fee = $fee;
            $locked->total = max(0, (float) $locked->subtotal - (float) $locked->discount + $fee);
            $locked->shipping_fee_set_at = now();
            $locked->shipping_fee_set_by = $user?->id;
            $locked->notes = trim((string) preg_replace('/\[Zone hors liste[^\]]*\]\s*/u', '', (string) $locked->notes)) ?: null;

            $paid = (float) $locked->amount_paid;

            if ($locked->payment_status !== PaymentStatus::Refunded && $paid > 0) {
                $isFullyPaid = $paid + 0.005 >= (float) $locked->total;
                $locked->amount_paid = min($paid, (float) $locked->total);
                $locked->payment_status = $isFullyPaid ? PaymentStatus::Paid : PaymentStatus::Partial;
                $locked->paid_at = $isFullyPaid ? ($locked->paid_at ?? now()) : null;
            }

            $locked->save();

            return $locked;
        });

        $order->setRawAttributes($fresh->getAttributes(), true);

        return $order;
    }

    public static function changePaymentStatus(Order $order, PaymentStatus $paymentStatus): Order
    {
        $order->payment_status = $paymentStatus;

        if ($paymentStatus === PaymentStatus::Paid) {
            $order->amount_paid = $order->total;
        } elseif ($paymentStatus === PaymentStatus::Unpaid) {
            $order->amount_paid = 0;
        }

        $order->paid_at = $paymentStatus === PaymentStatus::Paid ? ($order->paid_at ?? now()) : null;
        $order->save();

        return $order;
    }
}
