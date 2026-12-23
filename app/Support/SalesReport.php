<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\OrderChannel;
use App\OrderStatus;
use App\PaymentMethod;
use App\PaymentStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Figures for the admin dashboard over a period, compared with the previous period of the same length.
 */
class SalesReport
{
    /**
     * Periods offered in the dashboard selector.
     *
     * @var array<string, string>
     */
    public const PERIODS = [
        'today' => 'Aujourd’hui',
        'yesterday' => 'Hier',
        '7d' => '7 derniers jours',
        '30d' => '30 derniers jours',
        'month' => 'Ce mois-ci',
        'last_month' => 'Mois dernier',
        '90d' => '90 derniers jours',
        'year' => 'Cette année',
        'custom' => 'Dates personnalisées',
    ];

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public readonly CarbonImmutable $previousFrom;

    public readonly CarbonImmutable $previousTo;

    public function __construct(public readonly string $period = '30d', ?CarbonImmutable $customFrom = null, ?CarbonImmutable $customTo = null)
    {
        $today = CarbonImmutable::now()->endOfDay();

        [$from, $to] = match ($period) {
            'today' => [$today->startOfDay(), $today],
            'yesterday' => [$today->subDay()->startOfDay(), $today->subDay()],
            '7d' => [$today->subDays(6)->startOfDay(), $today],
            'month' => [$today->startOfMonth(), $today],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            '90d' => [$today->subDays(89)->startOfDay(), $today],
            'year' => [$today->startOfYear(), $today],
            'custom' => self::customRange($customFrom, $customTo, $today),
            default => [$today->subDays(29)->startOfDay(), $today],
        };

        $this->from = $from;
        $this->to = $to;

        $days = (int) $this->from->diffInDays($this->to) + 1;
        $this->previousTo = $this->from->subSecond();
        $this->previousFrom = $this->from->subDays($days);
    }

    /**
     * Builds a report from the request's period, or from its `from` / `to` dates (Y-m-d) when one is given.
     */
    public static function fromRequest(?string $period, ?string $from = null, ?string $to = null): self
    {
        $start = self::parseDate($from);
        $end = self::parseDate($to);

        if ($start !== null || $end !== null) {
            return new self('custom', $start, $end);
        }

        return new self(array_key_exists((string) $period, self::PERIODS) && $period !== 'custom' ? (string) $period : '30d');
    }

    /**
     * The period of the same length just before this one.
     */
    public function previous(): self
    {
        return new self('custom', $this->previousFrom, $this->previousTo);
    }

    public function label(): string
    {
        if ($this->period === 'custom') {
            return 'Du '.$this->from->translatedFormat('j M Y').' au '.$this->to->translatedFormat('j M Y');
        }

        return self::PERIODS[$this->period];
    }

    public function days(): int
    {
        return (int) $this->from->startOfDay()->diffInDays($this->to->startOfDay()) + 1;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private static function customRange(?CarbonImmutable $from, ?CarbonImmutable $to, CarbonImmutable $today): array
    {
        $to = $to?->endOfDay() ?? $today;
        $from = $from?->startOfDay() ?? $to->subDays(29)->startOfDay();

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }

        if ($to->greaterThan($today)) {
            $to = $today;
        }

        return [$from->greaterThan($to) ? $to->startOfDay() : $from, $to];
    }

    private static function parseDate(?string $value): ?CarbonImmutable
    {
        if ($value === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Headline numbers with their evolution against the previous period.
     *
     * @return array{revenue: float, revenue_change: float|null, orders: int, orders_change: float|null, average_basket: float, average_basket_change: float|null, units: int}
     */
    public function totals(): array
    {
        $current = $this->aggregate($this->from, $this->to);
        $previous = $this->aggregate($this->previousFrom, $this->previousTo);

        return [
            'revenue' => $current['revenue'],
            'revenue_change' => $this->change($current['revenue'], $previous['revenue']),
            'orders' => $current['orders'],
            'orders_change' => $this->change($current['orders'], $previous['orders']),
            'average_basket' => $current['average'],
            'average_basket_change' => $this->change($current['average'], $previous['average']),
            'units' => $this->unitsSold($this->from, $this->to),
        ];
    }

    /**
     * Revenue per day over the period (days without sales included as 0).
     *
     * @return Collection<string, float>
     */
    public function dailyRevenue(): Collection
    {
        return $this->daily(fn (Collection $orders): float => (float) $orders->sum('total'));
    }

    /**
     * Number of orders per day over the period.
     *
     * @return Collection<string, float>
     */
    public function dailyOrders(): Collection
    {
        return $this->daily(fn (Collection $orders): float => (float) $orders->count());
    }

    /**
     * Revenue by category, largest first, grouped beyond the top 5 into "Autres".
     *
     * @return Collection<int, array{name: string, value: float, share: float}>
     */
    public function revenueByCategory(): Collection
    {
        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->whereIn('orders.status', $this->billableValues())
            ->whereBetween('orders.placed_at', [$this->from, $this->to])
            ->groupBy('categories.id', 'categories.name')
            ->selectRaw('categories.name as name, SUM(order_items.line_total) as value')
            ->orderByDesc('value')
            ->get()
            ->map(fn ($row): array => ['name' => $row->name, 'value' => (float) $row->value]);

        if ($rows->count() > 6) {
            $rows = $rows->take(5)->push(['name' => 'Autres', 'value' => (float) $rows->slice(5)->sum('value')]);
        }

        $total = max((float) $rows->sum('value'), 0.01);

        return $rows->map(fn (array $row): array => $row + ['share' => round($row['value'] / $total * 100, 1)])->values();
    }

    /**
     * Share of stock sold over the period, per category (sell-through rate).
     *
     * @return Collection<int, array{name: string, sold: int, stock: int, rate: int}>
     */
    public function sellThroughByCategory(int $limit = 5): Collection
    {
        $sold = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('orders.status', $this->billableValues())
            ->whereBetween('orders.placed_at', [$this->from, $this->to])
            ->groupBy('products.category_id')
            ->selectRaw('products.category_id as category_id, SUM(order_items.quantity) as units')
            ->pluck('units', 'category_id');

        return Category::query()
            ->withSum('products as stock', 'stock')
            ->get()
            ->map(function (Category $category) use ($sold): array {
                $units = (int) ($sold[$category->id] ?? 0);
                $stock = (int) $category->stock;

                return [
                    'name' => $category->name,
                    'sold' => $units,
                    'stock' => $stock,
                    'rate' => $units + $stock > 0 ? (int) round($units / ($units + $stock) * 100) : 0,
                ];
            })
            ->sortByDesc('sold')
            ->take($limit)
            ->values();
    }

    /**
     * Best-selling products over the period (units and revenue).
     *
     * @return Collection<int, array{name: string, variant: string, image: string|null, units: int, revenue: float}>
     */
    public function topProducts(int $limit = 5): Collection
    {
        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', $this->billableValues())
            ->whereBetween('orders.placed_at', [$this->from, $this->to])
            ->whereNotNull('order_items.product_id')
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id as product_id, SUM(order_items.quantity) as units, SUM(order_items.line_total) as revenue')
            ->orderByDesc('units')
            ->limit($limit)
            ->get();

        $products = Product::query()->whereIn('id', $rows->pluck('product_id'))->get()->keyBy('id');

        return $rows->map(fn ($row): array => [
            'id' => (int) $row->product_id,
            'name' => $products[$row->product_id]->name ?? 'Produit supprimé',
            'variant' => $products[$row->product_id]->variant ?? '',
            'image' => $products[$row->product_id]?->image_url,
            'units' => (int) $row->units,
            'revenue' => (float) $row->revenue,
        ])->values();
    }

    /**
     * Orders placed over the period, by status.
     *
     * @return Collection<string, int>
     */
    public function ordersByStatus(): Collection
    {
        $counts = Order::query()->whereBetween('placed_at', [$this->from, $this->to])
            ->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $status): array => [$status->value => (int) ($counts[$status->value] ?? 0)]);
    }

    public function newCustomers(): int
    {
        return Customer::query()->whereBetween('created_at', [$this->from, $this->to])->count();
    }

    /**
     * @return array{active: int, low: int, out: int, healthy_rate: int}
     */
    public function stockHealth(): array
    {
        $active = Product::query()->active()->count();
        $low = Product::query()->active()->lowStock()->where('stock', '>', 0)->count();
        $out = Product::query()->active()->where('stock', 0)->count();

        return [
            'active' => $active,
            'low' => $low,
            'out' => $out,
            'healthy_rate' => $active > 0 ? (int) round(($active - $low - $out) / $active * 100) : 100,
        ];
    }

    /**
     * Sales grouped by day, ISO week or month (granularity chosen by the admin).
     *
     * @return Collection<int, array{key: string, label: string, orders: int, revenue: float, average: float, units: int}>
     */
    public function timeline(string $group = 'day'): Collection
    {
        $group = in_array($group, ['day', 'week', 'month'], true) ? $group : 'day';

        $orders = Order::query()->billable()->whereBetween('placed_at', [$this->from, $this->to])
            ->withSum('items as units', 'quantity')
            ->get(['id', 'total', 'placed_at']);

        $sales = $orders
            ->groupBy(fn (Order $order): string => match ($group) {
                'week' => $order->placed_at->copy()->startOfWeek()->toDateString(),
                'month' => $order->placed_at->format('Y-m'),
                default => $order->placed_at->toDateString(),
            })
            ->map(function (Collection $rows, string $key) use ($group): array {
                $revenue = (float) $rows->sum('total');

                return [
                    'key' => $key,
                    'label' => $this->periodLabel($group, $key),
                    'orders' => $rows->count(),
                    'revenue' => $revenue,
                    'average' => $rows->count() > 0 ? $revenue / $rows->count() : 0.0,
                    'units' => (int) $rows->sum('units'),
                ];
            })
            ->all();

        return collect($this->periodKeys($group))->map(fn (string $key): array => $sales[$key] ?? [
            'key' => $key,
            'label' => $this->periodLabel($group, $key),
            'orders' => 0,
            'revenue' => 0.0,
            'average' => 0.0,
            'units' => 0,
        ])->values();
    }

    /**
     * Every day, week (Monday) or month of the period, so empty ones appear as zero.
     *
     * @return list<string>
     */
    private function periodKeys(string $group): array
    {
        $keys = [];

        foreach (CarbonPeriod::create($this->from->startOfDay(), '1 day', $this->to->startOfDay()) as $day) {
            $keys[match ($group) {
                'week' => $day->copy()->startOfWeek()->toDateString(),
                'month' => $day->format('Y-m'),
                default => $day->toDateString(),
            }] = true;
        }

        return array_map('strval', array_keys($keys));
    }

    private function periodLabel(string $group, string $key): string
    {
        return match ($group) {
            'week' => 'Sem. du '.CarbonImmutable::parse($key)->translatedFormat('j M'),
            'month' => CarbonImmutable::parse($key.'-01')->translatedFormat('F Y'),
            default => CarbonImmutable::parse($key)->translatedFormat('D j M'),
        };
    }

    /**
     * Revenue split by payment method, channel or delivery city.
     *
     * @param  'payment_method'|'channel'|'shipping_city'  $column
     * @return Collection<int, array{name: string, orders: int, value: float, share: float}>
     */
    public function breakdown(string $column, int $limit = 8): Collection
    {
        abort_unless(in_array($column, ['payment_method', 'channel', 'shipping_city'], true), 500);

        $rows = Order::query()->billable()->whereBetween('placed_at', [$this->from, $this->to])
            ->groupBy($column)
            ->selectRaw($column.' as name, COUNT(*) as orders, SUM(total) as value')
            ->orderByDesc('value')
            ->get()
            ->map(function ($row) use ($column): array {
                $raw = $row->getRawOriginal('name');

                return [
                    'name' => match ($column) {
                        'payment_method' => PaymentMethod::tryFrom((string) $raw)?->label() ?? (string) $raw,
                        'channel' => OrderChannel::tryFrom((string) $raw)?->label() ?? (string) $raw,
                        default => trim((string) $raw) !== '' ? (string) $raw : 'Non renseignée',
                    },
                    'orders' => (int) $row->orders,
                    'value' => (float) $row->value,
                ];
            });

        $total = max((float) $rows->sum('value'), 0.01);

        return $rows->take($limit)->map(fn (array $row): array => $row + ['share' => round($row['value'] / $total * 100, 1)])->values();
    }

    /**
     * Revenue by brand over the period.
     *
     * @return Collection<int, array{name: string, units: int, value: float, share: float}>
     */
    public function revenueByBrand(int $limit = 8): Collection
    {
        $rows = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->whereIn('orders.status', $this->billableValues())
            ->whereBetween('orders.placed_at', [$this->from, $this->to])
            ->groupBy('brands.id', 'brands.name')
            ->selectRaw('brands.name as name, SUM(order_items.quantity) as units, SUM(order_items.line_total) as value')
            ->orderByDesc('value')
            ->get()
            ->map(fn ($row): array => ['name' => $row->name ?? 'Sans marque', 'units' => (int) $row->units, 'value' => (float) $row->value]);

        $total = max((float) $rows->sum('value'), 0.01);

        return $rows->take($limit)->map(fn (array $row): array => $row + ['share' => round($row['value'] / $total * 100, 1)])->values();
    }

    /**
     * Orders (not cancelled) by hour of the day and by weekday, to see when customers buy.
     *
     * @return array{hours: array<int, int>, weekdays: array<int, int>}
     */
    public function rhythm(): array
    {
        $hours = array_fill(0, 24, 0);
        $weekdays = array_fill(1, 7, 0);

        Order::query()->where('status', '!=', OrderStatus::Cancelled->value)->whereBetween('placed_at', [$this->from, $this->to])
            ->get(['placed_at'])
            ->each(function (Order $order) use (&$hours, &$weekdays): void {
                $hours[(int) $order->placed_at->format('G')]++;
                $weekdays[$order->placed_at->dayOfWeekIso]++;
            });

        return ['hours' => $hours, 'weekdays' => $weekdays];
    }

    /**
     * Order handling health over the period: waiting, unpaid, cancelled.
     *
     * @return array{received: int, pending: int, pending_amount: float, cancelled: int, cancel_rate: float, unpaid_delivered: int, collected: float}
     */
    public function operations(): array
    {
        $orders = Order::query()->whereBetween('placed_at', [$this->from, $this->to])->get(['status', 'payment_status', 'total']);
        $pending = $orders->where('status', OrderStatus::Pending);
        $cancelled = $orders->where('status', OrderStatus::Cancelled);

        return [
            'received' => $orders->count(),
            'pending' => $pending->count(),
            'pending_amount' => (float) $pending->sum('total'),
            'cancelled' => $cancelled->count(),
            'cancel_rate' => $orders->count() > 0 ? round($cancelled->count() / $orders->count() * 100, 1) : 0.0,
            'unpaid_delivered' => $orders->where('status', OrderStatus::Delivered)->where('payment_status', PaymentStatus::Unpaid)->count(),
            'collected' => (float) $orders->where('payment_status', PaymentStatus::Paid)->sum('total'),
        ];
    }

    /**
     * Snapshot of today's sales for the dashboard: revenue, orders received, waiting orders, compared with yesterday.
     *
     * @return array{revenue: float, revenue_change: float|null, orders: int, orders_change: float|null, received: int, pending: int, pending_amount: float, units: int, last_order: CarbonImmutable|null}
     */
    public static function today(): array
    {
        $today = new self('today');
        $yesterday = new self('yesterday');
        $current = $today->aggregate($today->from, $today->to);
        $previous = $today->aggregate($yesterday->from, $yesterday->to);
        $waiting = Order::query()->where('status', OrderStatus::Pending->value);
        $received = Order::query()->whereBetween('placed_at', [$today->from, $today->to])->count();
        $last = Order::query()->where('status', '!=', OrderStatus::Cancelled->value)->whereBetween('placed_at', [$today->from, $today->to])->max('placed_at');

        return [
            'revenue' => $current['revenue'],
            'revenue_change' => $today->change($current['revenue'], $previous['revenue']),
            'orders' => $current['orders'],
            'orders_change' => $today->change($current['orders'], $previous['orders']),
            'received' => $received,
            'pending' => (clone $waiting)->count(),
            'pending_amount' => (float) (clone $waiting)->sum('total'),
            'units' => $today->unitsSold($today->from, $today->to),
            'last_order' => $last ? CarbonImmutable::parse($last) : null,
        ];
    }

    /**
     * @return array{revenue: float, orders: int, average: float}
     */
    private function aggregate(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = Order::query()->billable()->whereBetween('placed_at', [$from, $to])
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(total), 0) as revenue')
            ->first();

        $orders = (int) $row->orders;
        $revenue = (float) $row->revenue;

        return ['revenue' => $revenue, 'orders' => $orders, 'average' => $orders > 0 ? $revenue / $orders : 0.0];
    }

    private function unitsSold(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) OrderItem::query()
            ->whereHas('order', fn ($query) => $query->billable()->whereBetween('placed_at', [$from, $to]))
            ->sum('quantity');
    }

    /**
     * @param  callable(Collection<int, Order>): float  $measure
     * @return Collection<string, float>
     */
    private function daily(callable $measure): Collection
    {
        $orders = Order::query()->billable()->whereBetween('placed_at', [$this->from, $this->to])
            ->get(['total', 'placed_at'])
            ->groupBy(fn (Order $order): string => $order->placed_at->toDateString());

        return collect(CarbonPeriod::create($this->from, '1 day', $this->to->startOfDay()))
            ->mapWithKeys(fn ($day): array => [
                $day->toDateString() => $measure($orders->get($day->toDateString(), collect())),
            ]);
    }

    private function change(float|int $current, float|int $previous): ?float
    {
        if ((float) $previous === 0.0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }

    /**
     * @return list<string>
     */
    private function billableValues(): array
    {
        return array_map(fn (OrderStatus $status): string => $status->value, OrderStatus::billable());
    }
}
