<?php

namespace App\Support;

use App\Models\EventPage;
use App\Models\Product;
use App\Models\Setting;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Offers of the event pages: parsing of what the admin types, display data for the public page,
 * and the cart discount (computed on the server from the cart contents, never sent by the browser).
 */
class EventOffers
{
    /**
     * « slug | quantité » per line; the quantity is optional (1).
     *
     * @return list<array{slug: string, qty: int}>
     */
    public static function parseItems(string $text): array
    {
        $items = [];

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (preg_match('/^(.+?)\s*(?:\||x|×|\*)\s*(\d+)$/iu', $line, $match)) {
                $slug = trim($match[1]);
                $qty = (int) $match[2];
            } else {
                $slug = $line;
                $qty = 1;
            }

            $slug = Str::slug($slug);

            if ($slug !== '') {
                $items[] = ['slug' => $slug, 'qty' => max(1, min(99, $qty))];
            }
        }

        return $items;
    }

    /**
     * @param  list<array{slug: string, qty: int}>  $items
     */
    public static function itemsToText(array $items): string
    {
        return collect($items)->map(fn (array $item): string => $item['slug'].' | '.$item['qty'])->implode("\n");
    }

    /**
     * Offers as stored in the page: items parsed, ids kept (or generated), prices cast.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public static function normalize(array $rows): array
    {
        $offers = [];

        foreach ($rows as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            $items = static::parseItems((string) ($row['items'] ?? ''));

            if ($title === '' && $items === []) {
                continue;
            }

            $offers[] = [
                'id' => (string) ($row['id'] ?? '') !== '' ? (string) $row['id'] : Str::lower(Str::random(8)),
                'title' => $title,
                'text' => trim((string) ($row['text'] ?? '')),
                'items' => $items,
                'offer_price' => max(0, (float) ($row['offer_price'] ?? 0)),
                'old_price' => ($row['old_price'] ?? '') !== '' && $row['old_price'] !== null ? max(0, (float) $row['old_price']) : null,
                'badge' => trim((string) ($row['badge'] ?? '')),
                'button' => trim((string) ($row['button'] ?? '')),
                'mode' => ($row['mode'] ?? 'pack') === 'discount' ? 'discount' : 'pack',
                'image' => ($row['image'] ?? '') !== '' ? (string) $row['image'] : null,
                'is_active' => filter_var($row['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $offers;
    }

    /**
     * Form values of the offers (items back to text).
     *
     * @param  array<int, array<string, mixed>>  $offers
     * @return list<array<string, mixed>>
     */
    public static function forForm(array $offers): array
    {
        return collect($offers)->map(fn (array $offer): array => [
            'id' => $offer['id'] ?? '',
            'title' => $offer['title'] ?? '',
            'text' => $offer['text'] ?? '',
            'items' => static::itemsToText((array) ($offer['items'] ?? [])),
            'offer_price' => $offer['offer_price'] ?? '',
            'old_price' => $offer['old_price'] ?? '',
            'badge' => $offer['badge'] ?? '',
            'button' => $offer['button'] ?? '',
            'mode' => static::mode($offer),
            'image' => $offer['image'] ?? '',
            'is_active' => $offer['is_active'] ?? true,
        ])->all();
    }

    /**
     * Slugs written in the offers that do not match an active product.
     *
     * @param  list<array<string, mixed>>  $offers
     * @return list<string>
     */
    public static function unknownSlugs(array $offers): array
    {
        $slugs = collect($offers)->pluck('items')->flatten(1)->pluck('slug')->unique()->values();

        if ($slugs->isEmpty()) {
            return [];
        }

        $known = Product::query()->whereIn('slug', $slugs)->pluck('slug');

        return $slugs->diff($known)->values()->all();
    }

    /**
     * Display data of a page's offers, with live prices.
     *
     * @return list<array<string, mixed>>
     */
    public static function present(EventPage $page): array
    {
        $offers = collect((array) $page->offers)->filter(fn (array $offer): bool => ($offer['is_active'] ?? true) && ! empty($offer['items']))->values();
        $products = Product::query()->active()->whereIn('slug', $offers->pluck('items')->flatten(1)->pluck('slug')->unique())->get()->keyBy('slug');
        $presented = [];

        foreach ($offers as $offer) {
            $items = [];
            $regular = 0.0;
            $available = true;

            foreach ($offer['items'] as $item) {
                $product = $products[$item['slug']] ?? null;

                if (! $product || $product->hasVariants()) {
                    $available = false;

                    continue;
                }

                $stock = $product->sellableStock();
                $available = $available && ($stock === null || $stock >= $item['qty']);
                $regular += (float) $product->price * $item['qty'];
                $items[] = ['slug' => $product->slug, 'name' => $product->name, 'image' => $product->image_url, 'qty' => $item['qty'], 'price' => (float) $product->price];
            }

            if ($items === []) {
                continue;
            }

            $old = $offer['old_price'] ?? null;
            $old = $old !== null && $old > 0 ? (float) $old : $regular;
            $price = (float) $offer['offer_price'];

            $presented[] = [
                'id' => $offer['id'],
                'mode' => static::mode($offer),
                'button' => (string) ($offer['button'] ?? ''),
                'cart_key' => 'pack~'.$offer['id'],
                'url' => route('event.pack', [$page, $offer['id']]),
                'stock' => static::packStock($items, $offer),
                'title' => $offer['title'] !== '' ? $offer['title'] : collect($items)->pluck('name')->implode(' + '),
                'text' => $offer['text'] ?? '',
                'badge' => $offer['badge'] ?? '',
                'image' => Setting::imageUrl($offer['image'] ?? null),
                'items' => $items,
                'price' => $price,
                'old_price' => $old > $price ? $old : null,
                'percent' => $old > 0 && $old > $price ? (int) round(($old - $price) / $old * 100) : 0,
                'available' => $available,
                'payload' => static::mode($offer) === 'pack'
                    ? json_encode([['slug' => 'pack~'.$offer['id'], 'qty' => 1]], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG)
                    : json_encode(array_map(fn (array $item): array => ['slug' => $item['slug'], 'qty' => $item['qty']], $items), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG),
            ];
        }

        return $presented;
    }

    /**
     * « pack » (indivisible lot sold as one article) or « discount » (automatic discount when all products are in the cart).
     *
     * @param  array<string, mixed>  $offer
     */
    public static function mode(array $offer): string
    {
        return ($offer['mode'] ?? 'pack') === 'discount' ? 'discount' : 'pack';
    }

    /**
     * Units of a pack the stock allows (null = unlimited).
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $offer
     */
    private static function packStock(array $items, array $offer): ?int
    {
        $min = null;
        $products = Product::query()->active()->whereIn('slug', collect($items)->pluck('slug'))->get()->keyBy('slug');

        foreach ($offer['items'] as $item) {
            $stock = ($products[$item['slug']] ?? null)?->sellableStock();

            if ($stock !== null) {
                $units = intdiv(max(0, (int) $stock), max(1, (int) $item['qty']));
                $min = $min === null ? $units : min($min, $units);
            }
        }

        return $min;
    }

    /**
     * A live pack by offer id, with the page it belongs to.
     *
     * @return array{event: EventPage, offer: array<string, mixed>}|null
     */
    public static function findPack(string $offerId): ?array
    {
        foreach (static::liveEvents() as $event) {
            foreach ((array) $event->offers as $offer) {
                if (($offer['id'] ?? null) === $offerId && ($offer['is_active'] ?? true) && ! empty($offer['items']) && static::mode($offer) === 'pack') {
                    return ['event' => $event, 'offer' => $offer];
                }
            }
        }

        return null;
    }

    /**
     * Cart entries of the live packs for the browser catalogue, keyed « pack~offerId ».
     *
     * @return array<string, array<string, mixed>>
     */
    public static function clientEntries(): array
    {
        $entries = [];

        foreach (static::liveEvents() as $event) {
            foreach (static::present($event) as $offer) {
                if ($offer['mode'] !== 'pack') {
                    continue;
                }

                $entries[$offer['cart_key']] = [
                    'slug' => $offer['cart_key'], 'name' => $offer['title'], 'variant' => 'Pack de '.collect($offer['items'])->sum('qty').' produits', 'brand' => '', 'category' => '',
                    'price' => $offer['price'], 'old_price' => $offer['old_price'], 'off' => $offer['percent'], 'rating' => 0, 'reviews' => 0, 'kind' => 'pack',
                    'c1' => '', 'c2' => '', 'label' => $offer['title'], 'is_new' => false, 'hot' => false, 'stock' => $offer['available'] ? $offer['stock'] : 0, 'sold' => 0,
                    'description' => $offer['text'], 'image' => $offer['image'] ?: ($offer['items'][0]['image'] ?? null), 'virtual' => true, 'pack' => true, 'url' => $offer['url'],
                ];
            }
        }

        return $entries;
    }

    /**
     * Order lines of a pack bought « times » times: its products at their real quantities, the pack price spread
     * over them in proportion to their regular prices (the lines add up to the pack price).
     *
     * @return list<array{product: Product, variant: null, quantity: int, unit_price: float, pack: string}>
     *
     * @throws DomainException when the pack is no longer sold or one of its products is unavailable
     */
    public static function packLines(string $offerId, int $times): array
    {
        $pack = static::findPack($offerId) ?? throw new DomainException('Un des packs du panier n’est plus disponible.');
        $offer = $pack['offer'];
        $products = Product::query()->active()->with('variants')->whereIn('slug', collect($offer['items'])->pluck('slug'))->get()->keyBy('slug');
        $rows = [];
        $regular = 0.0;

        foreach ($offer['items'] as $item) {
            $product = $products[$item['slug']] ?? null;

            if (! $product || $product->hasVariants()) {
                throw new DomainException('Le pack « '.($offer['title'] ?: 'offre').' » n’est plus disponible.');
            }

            $rows[] = [$product, (int) $item['qty']];
            $regular += (float) $product->price * (int) $item['qty'];
        }

        $price = (float) $offer['offer_price'];
        $precision = $price == floor($price) ? 0 : 2;
        $left = $price;
        $lines = [];
        $qtys = array_column($rows, 1);
        $absorber = array_search(min($qtys), $qtys, true);

        // the line with the smallest quantity takes the rounding remainder so the pack always adds up to its price
        foreach ($rows as $index => [$product, $qty]) {
            if ($index === $absorber) {
                continue;
            }

            $unit = round($price * ($regular > 0 ? (float) $product->price / $regular : 1 / (count($rows) * $qty)), $precision);
            $left -= $unit * $qty;
            $lines[$index] = ['product' => $product, 'variant' => null, 'quantity' => $qty * $times, 'unit_price' => $unit, 'pack' => $offer['title'] ?: $pack['event']->name];
        }

        [$product, $qty] = $rows[$absorber];
        $lines[$absorber] = ['product' => $product, 'variant' => null, 'quantity' => $qty * $times, 'unit_price' => round($left / $qty, $precision), 'pack' => $offer['title'] ?: $pack['event']->name];
        ksort($lines);

        return array_values($lines);
    }

    /**
     * Live event pages, in menu order.
     *
     * @return Collection<int, EventPage>
     */
    public static function liveEvents(): Collection
    {
        try {
            return EventPage::query()->live()->orderBy('position')->orderBy('id')->get();
        } catch (Throwable) {
            return new Collection;
        }
    }

    /**
     * Cart discount from the live offers: each offer applies as many times as the cart holds all of its products,
     * and the quantities used by an offer are no longer available to the next one.
     *
     * @param  list<array{product: Product, variant: mixed, quantity: int, unit_price: float}>  $lines
     * @return array{amount: float, applied: list<array{title: string, times: int, saving: float}>}
     */
    public static function discountFor(array $lines): array
    {
        $none = ['amount' => 0.0, 'applied' => []];
        $events = static::liveEvents();

        if ($events->isEmpty()) {
            return $none;
        }

        $stock = [];
        $prices = [];
        foreach ($lines as $line) {
            if ($line['variant'] !== null || ! empty($line['pack'])) {
                continue;
            }

            $slug = $line['product']->slug;
            $stock[$slug] = ($stock[$slug] ?? 0) + $line['quantity'];
            $prices[$slug] = (float) $line['unit_price'];
        }

        $amount = 0.0;
        $applied = [];

        foreach ($events as $event) {
            foreach ((array) $event->offers as $offer) {
                if (! ($offer['is_active'] ?? true) || empty($offer['items']) || static::mode($offer) !== 'discount') {
                    continue;
                }

                $times = PHP_INT_MAX;
                $regular = 0.0;

                foreach ($offer['items'] as $item) {
                    if (! isset($stock[$item['slug']])) {
                        $times = 0;
                        break;
                    }

                    $times = min($times, intdiv($stock[$item['slug']], max(1, (int) $item['qty'])));
                    $regular += $prices[$item['slug']] * $item['qty'];
                }

                $saving = round($regular - (float) $offer['offer_price'], 2);

                if ($times < 1 || $times === PHP_INT_MAX || $saving <= 0) {
                    continue;
                }

                foreach ($offer['items'] as $item) {
                    $stock[$item['slug']] -= $times * $item['qty'];
                }

                $amount += $saving * $times;
                $applied[] = ['title' => $offer['title'] ?: $event->name, 'times' => $times, 'saving' => $saving * $times];
            }
        }

        return ['amount' => $amount, 'applied' => $applied];
    }
}
