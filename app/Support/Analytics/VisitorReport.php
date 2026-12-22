<?php

namespace App\Support\Analytics;

use App\Models\Product;
use App\Models\Visit;
use App\Models\VisitEvent;
use App\Support\SalesReport;
use Illuminate\Support\Collection;

/**
 * Visitor figures over a period (the same periods as the sales dashboard): traffic, sources, devices,
 * the shopping funnel, what visitors look at and do, and where buyers live.
 */
class VisitorReport
{
    private const CAP = 100000;

    /** @var Collection<int, Visit>|null */
    private ?Collection $visits = null;

    public function __construct(public readonly SalesReport $period) {}

    /**
     * @return Collection<int, Visit>
     */
    public function visits(): Collection
    {
        return $this->visits ??= Visit::query()->whereBetween('started_at', [$this->period->from, $this->period->to])->limit(self::CAP)->get();
    }

    /**
     * @return array{visitors: int, visits: int, pages: int, bounce_rate: float, avg_seconds: int, buyers: int, conversion: float, revenue: float, returning_share: float, pages_per_visit: float}
     */
    public function totals(): array
    {
        $visits = $this->visits();
        $count = $visits->count();
        $bounced = $visits->filter(fn (Visit $visit): bool => $visit->pages_count <= 1 && $visit->events_count === 0)->count();
        $timed = $visits->filter(fn (Visit $visit): bool => $visit->pages_count > 1);
        $buyers = $visits->whereNotNull('order_id');

        return [
            'visitors' => $visits->pluck('visitor_key')->unique()->count(),
            'visits' => $count,
            'pages' => (int) $visits->sum('pages_count'),
            'bounce_rate' => $count ? round($bounced / $count * 100, 1) : 0.0,
            'avg_seconds' => $timed->isEmpty() ? 0 : (int) round($timed->avg(fn (Visit $visit): int => max(0, $visit->last_seen_at->getTimestamp() - $visit->started_at->getTimestamp()))),
            'buyers' => $buyers->count(),
            'conversion' => $count ? round($buyers->count() / $count * 100, 2) : 0.0,
            'revenue' => (float) $buyers->sum('order_total'),
            'returning_share' => $count ? round($visits->where('is_returning', true)->count() / $count * 100, 1) : 0.0,
            'pages_per_visit' => $count ? round($visits->sum('pages_count') / $count, 1) : 0.0,
        ];
    }

    /**
     * Change in percent against the previous period of the same length, per headline figure.
     *
     * @return array<string, float|null>
     */
    public function changes(): array
    {
        $now = $this->totals();
        $before = (new self($this->period->previous()))->totals();

        return collect(['visitors', 'visits', 'pages', 'buyers'])->mapWithKeys(fn (string $key): array => [
            $key => $before[$key] > 0 ? round(($now[$key] - $before[$key]) / $before[$key] * 100, 1) : null,
        ])->all();
    }

    /**
     * Visits, visitors and buying visits per day (days without traffic included).
     *
     * @return Collection<string, array{visits: int, visitors: int, buyers: int}>
     */
    public function daily(): Collection
    {
        $byDay = $this->visits()->groupBy(fn (Visit $visit): string => $visit->started_at->format('Y-m-d'));
        $days = collect();

        for ($day = $this->period->from->startOfDay(); $day <= $this->period->to; $day = $day->addDay()) {
            $rows = $byDay->get($day->format('Y-m-d'), collect());
            $days[$day->format('Y-m-d')] = ['visits' => $rows->count(), 'visitors' => $rows->pluck('visitor_key')->unique()->count(), 'buyers' => $rows->whereNotNull('order_id')->count()];
        }

        return $days;
    }

    /**
     * The shopping path, each step counting visits (not repeated actions).
     *
     * @return list<array{label: string, count: int, share: float, step: float|null}>
     */
    public function funnel(): array
    {
        $count = fn (string $type): int => VisitEvent::query()->where('type', $type)->whereBetween('created_at', [$this->period->from, $this->period->to])->distinct()->count('visit_id');
        $steps = [
            ['Visites', $this->visits()->count()],
            ['Ont vu un produit', $count('product_view')],
            ['Ont ajouté au panier', $count('add_to_cart')],
            ['Ont commencé la commande', $count('begin_checkout')],
            ['Ont commandé', $this->visits()->whereNotNull('order_id')->count()],
        ];
        $top = max(1, $steps[0][1]);
        $previous = null;

        return array_map(function (array $step) use ($top, &$previous): array {
            $row = ['label' => $step[0], 'count' => $step[1], 'share' => round($step[1] / $top * 100, 1), 'step' => $previous === null ? null : ($previous > 0 ? round($step[1] / $previous * 100, 1) : 0.0)];
            $previous = $step[1];

            return $row;
        }, $steps);
    }

    /**
     * @param  'source'|'device'|'browser'|'os'|'country'|'city'|'region'  $column
     * @param  array<string, string>  $labels
     * @return Collection<int, array{name: string, count: int, share: float}>
     */
    public function share(string $column, array $labels = [], int $limit = 8): Collection
    {
        abort_unless(in_array($column, ['source', 'device', 'browser', 'os', 'country', 'city', 'region'], true), 500);

        $rows = $this->visits()->groupBy(fn (Visit $visit): string => (string) ($visit->{$column} ?? ''))->map->count()->sortDesc();
        $total = max(1, $rows->sum());

        return $rows->take($limit)->map(fn (int $count, string $key): array => [
            'name' => $labels[$key] ?? ($key !== '' ? $key : 'Inconnu'),
            'count' => $count,
            'share' => round($count / $total * 100, 1),
        ])->values();
    }

    /**
     * Campaigns tagged with utm_campaign, with their visits and orders.
     *
     * @return Collection<int, array{name: string, visits: int, orders: int}>
     */
    public function campaigns(): Collection
    {
        return $this->visits()->whereNotNull('utm_campaign')->groupBy('utm_campaign')->map(fn (Collection $rows, string $name): array => [
            'name' => $name, 'visits' => $rows->count(), 'orders' => $rows->whereNotNull('order_id')->count(),
        ])->sortByDesc('visits')->take(8)->values();
    }

    /**
     * @return Collection<int, array{name: string, count: int}>
     */
    public function topPages(int $limit = 10): Collection
    {
        return $this->eventCounts('page_view', 'path', $limit);
    }

    /**
     * @return Collection<int, array{name: string, count: int}>
     */
    public function topLanding(int $limit = 8): Collection
    {
        return $this->visits()->groupBy(fn (Visit $visit): string => (string) $visit->landing_path)->map->count()->sortDesc()->take($limit)
            ->map(fn (int $count, string $name): array => ['name' => $name, 'count' => $count])->values();
    }

    /**
     * @return Collection<int, array{name: string, count: int}>
     */
    public function topSearches(int $limit = 10): Collection
    {
        return $this->eventCounts('search', 'subject', $limit);
    }

    /**
     * Products people look at, with what they did next: views → cart → bought.
     *
     * @return Collection<int, array{name: string, views: int, carts: int, bought: int}>
     */
    public function productFunnel(int $limit = 10): Collection
    {
        $views = $this->eventCounts('product_view', 'subject', $limit);
        $carts = $this->eventCounts('add_to_cart', 'subject', 500)->pluck('count', 'name');
        $slugs = $views->pluck('name')->all();
        $products = Product::query()->whereIn('slug', $slugs)->get()->keyBy('slug');
        $bought = $this->period->topProducts(500)->pluck('units', 'id');

        return $views->map(fn (array $row): array => [
            'name' => $products[$row['name']]->name ?? $row['name'],
            'views' => $row['count'],
            'carts' => (int) ($carts[$row['name']] ?? 0),
            'bought' => (int) ($bought[$products[$row['name']]->id ?? 0] ?? 0),
        ]);
    }

    /**
     * What visitors do on the site, by kind of action.
     *
     * @return Collection<int, array{name: string, count: int, share: float}>
     */
    public function actions(): Collection
    {
        $rows = VisitEvent::query()->whereBetween('created_at', [$this->period->from, $this->period->to])->where('type', '!=', 'page_view')
            ->selectRaw('type, COUNT(*) as total')->groupBy('type')->orderByDesc('total')->get();
        $max = max(1, (int) $rows->max('total'));

        return $rows->map(fn ($row): array => ['name' => VisitEvent::TYPES[$row->type] ?? $row->type, 'count' => (int) $row->total, 'share' => round($row->total / $max * 100, 1)]);
    }

    /**
     * Visits by hour of the day and by weekday (1 = Monday).
     *
     * @return array{hours: array<int, int>, weekdays: array<int, int>}
     */
    public function rhythm(): array
    {
        $hours = array_fill(0, 24, 0);
        $weekdays = array_fill(1, 7, 0);

        foreach ($this->visits() as $visit) {
            $hours[(int) $visit->started_at->format('G')]++;
            $weekdays[(int) $visit->started_at->format('N')]++;
        }

        return ['hours' => $hours, 'weekdays' => $weekdays];
    }

    public function online(): int
    {
        return Visit::query()->where('last_seen_at', '>=', now()->subMinutes(5))->count();
    }

    /**
     * The latest visits with the pages and actions of each (what people did, step by step).
     *
     * @return Collection<int, Visit>
     */
    public function journeys(int $limit = 12): Collection
    {
        return Visit::query()->whereBetween('started_at', [$this->period->from, $this->period->to])->with(['events' => fn ($query) => $query->orderBy('id')->limit(40)])
            ->latest('last_seen_at')->limit($limit)->get();
    }

    /**
     * @return Collection<int, array{name: string, count: int}>
     */
    private function eventCounts(string $type, string $column, int $limit): Collection
    {
        return VisitEvent::query()->where('type', $type)->whereNotNull($column)->whereBetween('created_at', [$this->period->from, $this->period->to])
            ->selectRaw($column.' as name, COUNT(*) as total')->groupBy($column)->orderByDesc('total')->limit($limit)->get()
            ->map(fn ($row): array => ['name' => (string) $row->name, 'count' => (int) $row->total]);
    }
}
