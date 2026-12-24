<?php

namespace App\Support;

use App\Models\Product;
use DomainException;

/**
 * Translates the browser cart (« slug » or « slug~variantId » => quantity) into order lines.
 */
class CartResolver
{
    /**
     * @param  array<string, int|string>  $items
     * @return array<string, int>|null « productId » or « productId:variantId » => quantity, null when a product is unknown or inactive
     */
    public static function lines(array $items): ?array
    {
        $packs = array_filter($items, fn ($quantity, $key): bool => str_starts_with((string) $key, 'pack~'), ARRAY_FILTER_USE_BOTH);
        $items = array_diff_key($items, $packs);
        $slugs = collect(array_keys($items))->map(fn (string $key): string => explode('~', $key, 2)[0])->unique();
        $ids = Product::query()->active()->where('pack_only', false)->whereIn('slug', $slugs)->pluck('id', 'slug');

        if ($ids->count() !== $slugs->count()) {
            return null;
        }

        $lines = [];
        foreach ($packs as $key => $quantity) {
            $offerId = substr((string) $key, 5);

            if (EventOffers::findPack($offerId) === null) {
                return null;
            }

            $lines['pack:'.$offerId] = (int) $quantity;
        }

        foreach ($items as $key => $quantity) {
            [$slug, $variantId] = array_pad(explode('~', (string) $key, 2), 2, null);
            $lineKey = $ids[$slug].($variantId !== null && ctype_digit($variantId) ? ':'.$variantId : '');
            $lines[$lineKey] = ($lines[$lineKey] ?? 0) + (int) $quantity;
        }

        return $lines;
    }

    /**
     * Subtotal, promotions, offers and promo code base of a browser cart.
     *
     * @param  array<string, int|string>  $items
     * @return array{subtotal: float, deal: array<string, mixed>, offers: array<string, mixed>, code_base: float}
     *
     * @throws DomainException when a line cannot be resolved
     */
    public static function pricing(array $items): array
    {
        $lines = static::lines($items) ?? throw new DomainException('Un des produits du panier n’est plus disponible.');
        $resolved = OrderPlacement::resolveLines($lines);

        return ['subtotal' => array_sum(array_map(fn (array $line): float => $line['unit_price'] * $line['quantity'], $resolved))] + OrderPlacement::advantages($resolved);
    }

    /**
     * Discount of the live event offers for a browser cart.
     *
     * @param  array<string, int|string>  $items
     * @return array{amount: float, applied: list<array{title: string, times: int, saving: float}>}
     */
    public static function offerDiscount(array $items): array
    {
        $lines = static::lines($items);

        return $lines === null ? ['amount' => 0.0, 'applied' => []] : EventOffers::discountFor(OrderPlacement::resolveLines($lines));
    }

    /**
     * Whether the browser cart holds a pack.
     *
     * @param  array<string, int|string>  $items
     */
    public static function hasPack(array $items): bool
    {
        return array_filter(array_keys($items), fn ($key): bool => str_starts_with((string) $key, 'pack~')) !== [];
    }

    /**
     * Part of the cart already sold at a reduced price, which promo codes must not discount again.
     *
     * @param  array<string, int|string>  $items
     */
    public static function reducedAmount(array $items): float
    {
        $lines = static::lines($items);

        return $lines === null ? 0.0 : Promotions::reducedAmount(OrderPlacement::resolveLines($lines));
    }

    /**
     * Server-side subtotal of a cart (used by the promotion preview).
     *
     * @param  array<string, int|string>  $items
     *
     * @throws DomainException when a line cannot be resolved
     */
    public static function subtotal(array $items): float
    {
        $lines = static::lines($items) ?? throw new DomainException('Un des produits du panier n’est plus disponible.');

        return array_sum(array_map(
            fn (array $line): float => $line['unit_price'] * $line['quantity'],
            OrderPlacement::resolveLines($lines),
        ));
    }
}
