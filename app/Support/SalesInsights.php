<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\OrderStatus;
use Illuminate\Support\Collection;

/**
 * Plain-language findings drawn from a sales report: trend, best days, waiting orders, stock about to run out.
 */
class SalesInsights
{
    private const WEEKDAYS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    public function __construct(private readonly SalesReport $report) {}

    /**
     * @return Collection<int, array{tone: string, icon: string, title: string, text: string, url: string|null}>
     */
    public function all(): Collection
    {
        return collect([
            $this->trend(),
            $this->bestDay(),
            $this->rhythm(),
            $this->topCategory(),
            $this->waitingOrders(),
            $this->cancellations(),
            ...$this->stockRisks(),
        ])->filter()->values();
    }

    /**
     * @return array{tone: string, icon: string, title: string, text: string, url: string|null}|null
     */
    private function trend(): ?array
    {
        $totals = $this->report->totals();

        if ($totals['orders'] === 0) {
            return $this->item('amber', 'alert', 'Aucune vente sur la période', 'Aucune commande confirmée entre le '.$this->report->from->translatedFormat('j M').' et le '.$this->report->to->translatedFormat('j M Y').'.');
        }

        $change = $totals['revenue_change'];

        if ($change === null) {
            return $this->item('blue', 'trend-up', 'Première période d’activité', 'Chiffre d’affaires de '.Money::format($totals['revenue']).' sur '.$totals['orders'].' commande(s) ; pas de période précédente pour comparer.');
        }

        $up = $change >= 0;

        return $this->item($up ? 'green' : 'red', $up ? 'trend-up' : 'trend-down', $up ? 'Les ventes progressent' : 'Les ventes reculent',
            'Chiffre d’affaires '.($up ? 'en hausse' : 'en baisse').' de '.number_format(abs($change), 1, ',', ' ').' % par rapport à la période précédente ('.Money::format($totals['revenue']).').');
    }

    /**
     * @return array{tone: string, icon: string, title: string, text: string, url: string|null}|null
     */
    private function bestDay(): ?array
    {
        $days = $this->report->timeline('day')->where('orders', '>', 0);

        if ($days->count() < 2) {
            return null;
        }

        $best = $days->sortByDesc('revenue')->first();
        $average = $days->avg('revenue');

        return $this->item('violet', 'star', 'Meilleure journée : '.$best['label'], Money::format($best['revenue']).' sur '.$best['orders'].' commande(s), soit '.number_format($best['revenue'] / max($average, 0.01), 1, ',', ' ').' × la moyenne des jours vendeurs.');
    }

    /**
     * @return array{tone: string, icon: string, title: string, text: string, url: string|null}|null
     */
    private function rhythm(): ?array
    {
        $rhythm = $this->report->rhythm();

        if (array_sum($rhythm['hours']) < 5) {
            return null;
        }

        $hour = array_search(max($rhythm['hours']), $rhythm['hours'], true);
        $day = array_search(max($rhythm['weekdays']), $rhythm['weekdays'], true);

        return $this->item('blue', 'clock', 'Vos clients commandent surtout le '.self::WEEKDAYS[$day], 'Pic d’activité entre '.$hour.' h et '.($hour + 1).' h : c’est le bon moment pour publier une offre ou être joignable.');
    }

    /**
     * @return array{tone: string, icon: string, title: string, text: string, url: string|null}|null
     */
    private function topCategory(): ?array
    {
        $top = $this->report->revenueByCategory()->first();

        if (! $top) {
            return null;
        }

        return $this->item('violet', 'pie', 'Catégorie en tête : '.$top['name'], number_format($top['share'], 1, ',', ' ').' % du chiffre d’affaires ('.Money::format($top['value']).').'
            .($top['share'] > 60 ? ' Attention : les ventes dépendent beaucoup de cette seule catégorie.' : ''));
    }

    /**
     * @return array{tone: string, icon: string, title: string, text: string, url: string|null}|null
     */
    private function waitingOrders(): ?array
    {
        $hours = max(1, (int) Setting::get('report_pending_alert_hours'));
        $late = Order::query()->where('status', OrderStatus::Pending->value)->where('placed_at', '<=', now()->subHours($hours))->get(['total']);

        if ($late->isEmpty()) {
            return null;
        }

        return $this->item('red', 'orders', $late->count().' commande(s) en attente depuis plus de '.$hours.' h',
            'Soit '.Money::format((float) $late->sum('total')).' non traités : confirmez-les ou annulez-les.', route('admin.orders.index', ['status' => 'pending']));
    }

    /**
     * @return array{tone: string, icon: string, title: string, text: string, url: string|null}|null
     */
    private function cancellations(): ?array
    {
        $operations = $this->report->operations();
        $limit = (int) Setting::get('report_cancel_alert_rate');

        if ($operations['received'] < 5 || $operations['cancel_rate'] < $limit) {
            return null;
        }

        return $this->item('amber', 'alert', 'Taux d’annulation élevé : '.number_format($operations['cancel_rate'], 1, ',', ' ').' %', $operations['cancelled'].' commande(s) annulée(s) sur '.$operations['received'].' reçues.', route('admin.orders.index', ['status' => 'cancelled']));
    }

    /**
     * Products whose stock would run out soon at the sales pace of the period.
     *
     * @return list<array{tone: string, icon: string, title: string, text: string, url: string|null}>
     */
    private function stockRisks(): array
    {
        if (! Inventory::tracking()) {
            return [];
        }

        $coverLimit = max(1, (int) Setting::get('report_cover_days'));
        $days = max(1, $this->report->days());

        $sold = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', array_map(fn (OrderStatus $status): string => $status->value, OrderStatus::billable()))
            ->whereBetween('orders.placed_at', [$this->report->from, $this->report->to])
            ->whereNotNull('order_items.product_id')
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id as product_id, SUM(order_items.quantity) as units')
            ->pluck('units', 'product_id');

        if ($sold->isEmpty()) {
            return [];
        }

        $risks = Product::query()->active()->whereIn('id', $sold->keys())->get()
            ->map(function (Product $product) use ($sold, $days): array {
                $perDay = (float) $sold[$product->id] / $days;

                return ['product' => $product, 'cover' => $perDay > 0 ? $product->stock / $perDay : INF];
            })
            ->filter(fn (array $row): bool => $row['cover'] < $coverLimit)
            ->sortBy('cover')
            ->take(3);

        return $risks->map(fn (array $row): array => $this->item(
            $row['cover'] < 3 ? 'red' : 'amber',
            'box',
            $row['product']->name.' : stock pour environ '.max(0, (int) floor($row['cover'])).' jour(s)',
            $row['product']->stock.' en stock au rythme actuel des ventes. Pensez à réapprovisionner.',
            route('admin.stock.index'),
        ))->values()->all();
    }

    /**
     * @return array{tone: string, icon: string, title: string, text: string, url: string|null}
     */
    private function item(string $tone, string $icon, string $title, string $text, ?string $url = null): array
    {
        return compact('tone', 'icon', 'title', 'text', 'url');
    }
}
