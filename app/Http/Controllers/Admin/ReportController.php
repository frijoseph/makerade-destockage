<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Mail\ReportMailer;
use App\Support\SalesInsights;
use App\Support\SalesReport;
use App\Support\Spreadsheet\ComparisonSpreadsheet;
use App\Support\Spreadsheet\ReportSpreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.reports.index', $this->data($request));
    }

    /**
     * Print-ready A4 version of the report; the browser's print dialog saves it as a PDF.
     */
    public function pdf(Request $request): View
    {
        return view('documents.report', $this->data($request) + ['back' => route('admin.reports.index', $request->except('auto'))]);
    }

    /**
     * Two periods side by side: the one asked for (A) against another one (B), by default the period just before.
     */
    public function compare(Request $request): View
    {
        return view('admin.reports.compare', $this->comparison($request));
    }

    /**
     * Print-ready A4 version of the comparison; the browser's print dialog saves it as a PDF.
     */
    public function comparePdf(Request $request): View
    {
        return view('documents.report-compare', $this->comparison($request) + ['back' => route('admin.reports.compare', $request->except('auto'))]);
    }

    public function compareExcel(Request $request): BinaryFileResponse
    {
        $data = $this->comparison($request);
        $path = ComparisonSpreadsheet::build($data['a'], $data['b'], $data['metrics'], [
            'Catégories' => $data['categories'],
            'Paiements' => $data['payments'],
            'Villes' => $data['cities'],
            'Produits (quantités)' => $data['products'],
        ], $data['newCustomers']);

        return response()->download($path, 'comparaison-ventes-'.$data['a']->from->format('Y-m-d').'_vs_'.$data['b']->from->format('Y-m-d').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /**
     * @return array<string, mixed>
     */
    private function comparison(Request $request): array
    {
        $a = $this->report($request);
        $hasB = $request->filled('b_period') || $request->filled('b_from') || $request->filled('b_to');
        $b = $hasB ? SalesReport::fromRequest($request->query('b_period'), $request->query('b_from'), $request->query('b_to')) : $a->previous();

        $totalsA = $a->totals();
        $totalsB = $b->totals();
        $metrics = [];

        foreach (['revenue' => ['Chiffre d’affaires', true], 'orders' => ['Commandes confirmées', false], 'average_basket' => ['Panier moyen', true], 'units' => ['Articles vendus', false]] as $key => [$label, $money]) {
            $metrics[] = ['label' => $label, 'money' => $money, 'a' => (float) $totalsA[$key], 'b' => (float) $totalsB[$key], 'change' => $this->percentChange((float) $totalsA[$key], (float) $totalsB[$key])];
        }

        return [
            'a' => $a,
            'b' => $b,
            'metrics' => $metrics,
            'categories' => $this->mergeRows($a->revenueByCategory(), $b->revenueByCategory(), 'name', 'value'),
            'payments' => $this->mergeRows($a->breakdown('payment_method'), $b->breakdown('payment_method'), 'name', 'value'),
            'cities' => $this->mergeRows($a->breakdown('shipping_city'), $b->breakdown('shipping_city'), 'name', 'value'),
            'products' => $this->mergeRows($a->topProducts(10), $b->topProducts(10), 'name', 'units'),
            'newCustomers' => [$a->newCustomers(), $b->newCustomers()],
            'sameLength' => $a->days() === $b->days(),
        ];
    }

    /**
     * Joins two ranked lists on their name: one row per name with its value in A and in B, biggest first.
     *
     * @param  Collection<int, array<string, mixed>>  $a
     * @param  Collection<int, array<string, mixed>>  $b
     * @return Collection<int, array{name: string, a: float, b: float, change: float|null}>
     */
    private function mergeRows(Collection $a, Collection $b, string $nameKey, string $valueKey): Collection
    {
        $valuesA = $a->mapWithKeys(fn (array $row): array => [(string) $row[$nameKey] => (float) $row[$valueKey]]);
        $valuesB = $b->mapWithKeys(fn (array $row): array => [(string) $row[$nameKey] => (float) $row[$valueKey]]);

        return $valuesA->keys()->merge($valuesB->keys())->unique()->map(fn (string $name): array => [
            'name' => $name,
            'a' => $valuesA->get($name, 0.0),
            'b' => $valuesB->get($name, 0.0),
            'change' => $this->percentChange($valuesA->get($name, 0.0), $valuesB->get($name, 0.0)),
        ])->sortByDesc(fn (array $row): float => max($row['a'], $row['b']))->values();
    }

    private function percentChange(float $current, float $reference): ?float
    {
        return $reference === 0.0 ? null : round(($current - $reference) / $reference * 100, 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Request $request): array
    {
        $report = $this->report($request);
        $group = $this->group($request, $report);
        $totals = $report->totals();

        return [
            'report' => $report,
            'group' => $group,
            'totals' => $totals,
            'timeline' => $report->timeline($group),
            'dailyRevenue' => $report->dailyRevenue(),
            'dailyOrders' => $report->dailyOrders(),
            'byCategory' => $report->revenueByCategory(),
            'byBrand' => $report->revenueByBrand(),
            'byPayment' => $report->breakdown('payment_method'),
            'byChannel' => $report->breakdown('channel'),
            'byCity' => $report->breakdown('shipping_city'),
            'topProducts' => $report->topProducts(10),
            'statusCounts' => $report->ordersByStatus(),
            'operations' => $report->operations(),
            'rhythm' => $report->rhythm(),
            'newCustomers' => $report->newCustomers(),
            'insights' => (new SalesInsights($report))->all(),
        ];
    }

    public function export(Request $request): StreamedResponse
    {
        $report = $this->report($request);
        $group = $this->group($request, $report);
        $rows = $report->timeline($group);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['periode', 'commandes', 'articles', 'chiffre_affaires', 'panier_moyen'], ';');
            foreach ($rows as $row) {
                fputcsv($out, [$row['label'], $row['orders'], $row['units'], round($row['revenue'], 2), round($row['average'], 2)], ';');
            }
            fclose($out);
        }, 'rapport-ventes-'.$report->from->format('Y-m-d').'_'.$report->to->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function excel(Request $request): BinaryFileResponse
    {
        $report = $this->report($request);
        $path = ReportSpreadsheet::build($report, $this->group($request, $report));

        return response()->download($path, 'rapport-ventes-'.$report->from->format('Y-m-d').'_'.$report->to->format('Y-m-d').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /**
     * Mails the report currently on screen to the configured recipients (or to the person asking).
     */
    public function mail(Request $request): RedirectResponse
    {
        $report = $this->report($request);
        $to = ReportMailer::recipients() ?: array_filter([$request->user()->email]);

        try {
            ReportMailer::send($report, $this->group($request, $report), $to, (bool) Setting::get('report_mail_attach_excel'));
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['mail' => 'Échec de l’envoi : '.Str::limit($exception->getMessage(), 300)]);
        }

        $logged = in_array(config('mail.default'), ['log', 'array'], true);

        return back()->with('status', $logged
            ? 'Rapport écrit dans le journal (mode « '.config('mail.default').' ») : aucun e-mail réel n’est parti. Configurez le serveur d’envoi dans Paramètres > E-mails.'
            : 'Rapport envoyé à '.implode(', ', $to).'.');
    }

    private function report(Request $request): SalesReport
    {
        return SalesReport::fromRequest($request->query('period'), $request->query('from'), $request->query('to'));
    }

    /**
     * Grouping by day, week or month: the requested one, or a sensible default for the length of the period.
     */
    private function group(Request $request, SalesReport $report): string
    {
        $group = (string) $request->query('group');

        if (in_array($group, ['day', 'week', 'month'], true)) {
            return $group;
        }

        return match (true) {
            $report->days() > 120 => 'month',
            $report->days() > 45 => 'week',
            default => 'day',
        };
    }
}
