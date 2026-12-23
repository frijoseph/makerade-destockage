<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\PromotionRule;
use App\PromotionRuleType;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Quantity and gift promotions. The server computes every advantage from the cart contents; the browser only displays it.
 *
 * A product covered by several live promotions gets the single most advantageous one (ties: highest priority).
 * Inside one promotion, the money advantage is the best of the lot prices or percentage; gifts and free shipping add up.
 */
class ProductPromotions
{
    /**
     * Live promotions with their rules, highest priority first.
     *
     * @return Collection<int, Promotion>
     */
    public static function live(): Collection
    {
        try {
            return Promotion::query()->live()->with(['rules.giftProduct.variants', 'rules.giftVariant'])
                ->orderByDesc('priority')->orderBy('id')->get();
        } catch (Throwable) {
            return new Collection;
        }
    }

    /**
     * Advantages earned by order lines (as returned by OrderPlacement::resolveLines()).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{amount: float, applied: list<array{promotion_id: int, name: string, product: string, text: string, saving: float}>, gifts: list<array<string, mixed>>, free_shipping: bool, slugs: list<string>, excluded: list<string>, code_reduction: float, hints: list<string>}
     */
    public static function evaluate(array $lines): array
    {
        $result = ['amount' => 0.0, 'applied' => [], 'gifts' => [], 'free_shipping' => false, 'slugs' => [], 'excluded' => [], 'code_reduction' => 0.0, 'hints' => []];
        $live = static::live();

        if ($live->isEmpty()) {
            return $result;
        }

        $products = [];
        foreach ($lines as $line) {
            if (! empty($line['pack']) || ! empty($line['bonus'])) {
                continue;
            }

            $id = $line['product']->id;
            $products[$id] ??= ['product' => $line['product'], 'prices' => [], 'total' => 0.0];

            for ($i = 0; $i < $line['quantity']; $i++) {
                $products[$id]['prices'][] = (float) $line['unit_price'];
            }

            $products[$id]['total'] += $line['unit_price'] * $line['quantity'];
        }

        $gifts = [];
        foreach ($products as $productId => $entry) {
            $best = null;
            $qty = count($entry['prices']);

            foreach ($live as $promotion) {
                $rules = $promotion->rules->where('product_id', $productId);

                if ($rules->isEmpty()) {
                    continue;
                }

                $candidate = static::advantages($promotion, $rules, $entry['prices']);

                if ($candidate['worth'] > 0 && ($best === null || $candidate['worth'] > $best['worth'])) {
                    $best = $candidate;
                }

                if ($next = static::hint($rules, $qty, $entry['product'])) {
                    $result['hints'][] = $next;
                }
            }

            if ($best === null) {
                continue;
            }

            $promotion = $best['promotion'];
            $result['amount'] += $best['money'];
            $result['free_shipping'] = $result['free_shipping'] || $best['shipping'];
            $result['slugs'][] = $entry['product']->slug;

            if ($promotion->combinable_with_coupon) {
                $result['code_reduction'] += $best['money'];
            } else {
                $result['excluded'][] = $entry['product']->slug;
                $result['code_reduction'] += $entry['total'];
            }

            $result['applied'][] = [
                'promotion_id' => $promotion->id,
                'name' => $promotion->name,
                'product' => $entry['product']->name,
                'text' => implode(' · ', $best['texts']),
                'saving' => $best['money'],
            ];

            foreach ($best['gifts'] as $gift) {
                $key = $gift['rule']->gift_product_id.':'.(int) $gift['rule']->gift_variant_id;
                $gifts[$key] = ['rule' => $gift['rule'], 'quantity' => ($gifts[$key]['quantity'] ?? 0) + $gift['quantity'], 'name' => $promotion->name];
            }
        }

        $result['gifts'] = static::giftLines($gifts, $lines);
        $result['hints'] = array_values(array_unique($result['hints']));

        return $result;
    }

    /**
     * What one promotion gives for the units of one product.
     *
     * @param  Collection<int, PromotionRule>  $rules
     * @param  list<float>  $prices  one price per unit
     * @return array{promotion: Promotion, money: float, gifts: list<array{rule: PromotionRule, quantity: int}>, shipping: bool, texts: list<string>, worth: float}
     */
    private static function advantages(Promotion $promotion, Collection $rules, array $prices): array
    {
        rsort($prices);
        $qty = count($prices);
        $texts = [];
        $lots = $rules->where('type', PromotionRuleType::Lot)->filter(fn (PromotionRule $rule): bool => $rule->min_qty <= $qty);
        $money = static::lotSaving($lots, $prices);
        $fromPercent = 0.0;
        $percent = $rules->where('type', PromotionRuleType::Percent)->filter(fn (PromotionRule $rule): bool => $rule->min_qty <= $qty)->sortByDesc('value')->first();

        if ($percent) {
            $fromPercent = round(array_sum($prices) * min(100, $percent->value) / 100);
        }

        if ($fromPercent > $money) {
            $money = $fromPercent;
            $texts[] = static::describe($percent);
        } elseif ($money > 0) {
            foreach ($lots as $rule) {
                $texts[] = static::describe($rule);
            }
        }

        $gifts = [];
        $giftWorth = 0.0;
        foreach ($rules->where('type', PromotionRuleType::Gift) as $rule) {
            $times = intdiv($qty, max(1, $rule->min_qty));
            $times = $rule->max_times ? min($times, $rule->max_times) : $times;
            $product = $rule->giftProduct;

            if ($times < 1 || ! $product || ! $product->is_active) {
                continue;
            }

            $quantity = $times * max(1, $rule->gift_qty);
            $gifts[] = ['rule' => $rule, 'quantity' => $quantity];
            $giftWorth += static::giftPrice($rule) * $quantity;
            $texts[] = static::describe($rule);
        }

        $shipping = false;
        foreach ($rules->where('type', PromotionRuleType::Shipping) as $rule) {
            if ($qty >= $rule->min_qty) {
                $shipping = true;
                $texts[] = static::describe($rule);
            }
        }

        return ['promotion' => $promotion, 'money' => $money, 'gifts' => $gifts, 'shipping' => $shipping, 'texts' => $texts, 'worth' => $money + $giftWorth + ($shipping ? 1.0 : 0.0)];
    }

    /**
     * Best saving reachable by combining the lot prices, each unit used once (the dearest units are grouped first).
     *
     * @param  Collection<int, PromotionRule>  $lots
     * @param  list<float>  $prices  sorted from dearest to cheapest
     */
    private static function lotSaving(Collection $lots, array $prices): float
    {
        if ($lots->isEmpty()) {
            return 0.0;
        }

        $count = count($prices);
        $best = array_fill(0, $count + 1, 0.0);

        for ($i = $count - 1; $i >= 0; $i--) {
            $best[$i] = $best[$i + 1];

            foreach ($lots as $rule) {
                if ($i + $rule->min_qty <= $count) {
                    $saving = array_sum(array_slice($prices, $i, $rule->min_qty)) - $rule->value;
                    $best[$i] = max($best[$i], $saving + $best[$i + $rule->min_qty]);
                }
            }
        }

        return round($best[0], 2);
    }

    /**
     * Gift order lines at price 0, limited to the stock left once the paid units are served.
     *
     * @param  array<string, array{rule: PromotionRule, quantity: int, name: string}>  $gifts
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private static function giftLines(array $gifts, array $lines): array
    {
        $result = [];

        foreach ($gifts as $gift) {
            $rule = $gift['rule'];
            $product = $rule->giftProduct;
            $variant = $rule->giftVariant;

            if ($product->variants->contains('is_active', true) && (! $variant || ! $variant->is_active)) {
                continue;
            }

            $quantity = $gift['quantity'];

            if (Inventory::tracking()) {
                $paid = 0;
                foreach ($lines as $line) {
                    if ($line['product']->id === $product->id && ($line['variant']?->id) === $variant?->id) {
                        $paid += $line['quantity'];
                    }
                }

                $stock = $variant ? (int) $variant->stock : (int) $product->stock;
                $quantity = min($quantity, max(0, $stock - $paid));
            }

            if ($quantity > 0) {
                $result[] = ['product' => $product, 'variant' => $variant, 'quantity' => $quantity, 'unit_price' => 0.0, 'bonus' => $gift['name']];
            }
        }

        return $result;
    }

    private static function giftPrice(PromotionRule $rule): float
    {
        $product = $rule->giftProduct;

        return $rule->giftVariant instanceof ProductVariant
            ? (float) ($rule->giftVariant->price ?? $product->price)
            : (float) $product->price;
    }

    /**
     * Nudge when the customer is one or two units short of an advantage.
     *
     * @param  Collection<int, PromotionRule>  $rules
     */
    private static function hint(Collection $rules, int $qty, Product $product): ?string
    {
        $next = $rules->filter(fn (PromotionRule $rule): bool => $rule->min_qty > $qty && $rule->min_qty - $qty <= 2)->sortBy('min_qty')->first();

        return $next ? 'Ajoutez '.($next->min_qty - $qty).' « '.$product->name.' » pour profiter de : '.static::describe($next) : null;
    }

    /**
     * Customer-facing sentence of one advantage.
     */
    public static function describe(PromotionRule $rule, ?float $unitPrice = null): string
    {
        $qty = $rule->min_qty;

        if ($rule->type === PromotionRuleType::Lot) {
            $text = $qty.' pour '.Money::format($rule->value);

            return $unitPrice !== null && $unitPrice * $qty > $rule->value ? $text.' au lieu de '.Money::format($unitPrice * $qty) : $text;
        }

        if ($rule->type === PromotionRuleType::Percent) {
            return '−'.(float) $rule->value.' % dès '.$qty.($qty > 1 ? ' achetés' : ' acheté');
        }

        if ($rule->type === PromotionRuleType::Shipping) {
            return 'Livraison offerte dès '.$qty.($qty > 1 ? ' achetés' : ' acheté');
        }

        $gift = max(1, $rule->gift_qty);
        $bought = $qty.($qty > 1 ? ' achetés' : ' acheté');

        if ($rule->gift_product_id === $rule->product_id && ! $rule->gift_variant_id) {
            return $bought.' = '.$gift.($gift > 1 ? ' offerts' : ' offert');
        }

        $name = trim(($rule->giftProduct?->name ?? 'cadeau').($rule->giftVariant ? ' '.$rule->giftVariant->name : ''));

        return $bought.' = '.$gift.' « '.$name.' » offert'.($gift > 1 ? 's' : '');
    }

    /**
     * Display data per product slug, for cards, product pages and the promotions page.
     *
     * @return array<string, array{badge: string, name: string, ends_at: string|null, rules: list<array{qty: int, text: string}>}>
     */
    public static function forCatalog(): array
    {
        $map = [];
        $live = static::live();

        if ($live->isEmpty()) {
            return $map;
        }

        $live->load('rules.product');

        foreach ($live as $promotion) {
            foreach ($promotion->rules->groupBy('product_id') as $rules) {
                $product = $rules->first()->product;

                if (! $product || isset($map[$product->slug])) {
                    continue;
                }

                $texts = $rules->map(fn (PromotionRule $rule): array => ['qty' => $rule->min_qty, 'text' => static::describe($rule, (float) $product->price)])->values()->all();
                $map[$product->slug] = [
                    'badge' => $promotion->label ?: static::describe($rules->first()),
                    'name' => $promotion->name,
                    'ends_at' => $promotion->ends_at?->translatedFormat('j F'),
                    'rules' => $texts,
                ];
            }
        }

        return $map;
    }
}
