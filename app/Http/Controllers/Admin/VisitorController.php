<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Visit;
use App\Support\Analytics\VisitorReport;
use App\Support\SalesReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VisitorController extends Controller
{
    public function __invoke(Request $request): View
    {
        $period = SalesReport::fromRequest($request->query('period'), $request->query('from'), $request->query('to'));
        $report = new VisitorReport($period);

        return view('admin.visitors.index', [
            'report' => $report,
            'period' => $period,
            'totals' => $report->totals(),
            'changes' => $report->changes(),
            'daily' => $report->daily(),
            'funnel' => $report->funnel(),
            'sources' => $report->share('source', Visit::SOURCES),
            'devices' => $report->share('device', Visit::DEVICES),
            'browsers' => $report->share('browser'),
            'systems' => $report->share('os'),
            'countries' => $report->share('country'),
            'visitorCities' => $report->share('city', [], 10),
            'visitorRegions' => $report->share('region', [], 10),
            'campaigns' => $report->campaigns(),
            'topPages' => $report->topPages(),
            'landing' => $report->topLanding(),
            'searches' => $report->topSearches(),
            'products' => $report->productFunnel(),
            'bestSellers' => $period->topProducts(10),
            'cities' => $period->breakdown('shipping_city', 10),
            'actions' => $report->actions(),
            'rhythm' => $report->rhythm(),
            'online' => $report->online(),
            'journeys' => $report->journeys(),
            'enabled' => (bool) Setting::get('analytics_enabled'),
        ]);
    }
}
