<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Mail\ReportMailer;
use App\Support\SalesInsights;
use App\Support\SalesReport;
use App\Support\Spreadsheet\ReportSpreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
