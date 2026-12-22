<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\PaymentProofStatus;
use App\Support\Inventory;
use App\Support\SalesReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $report = SalesReport::fromRequest($request->query('period'), $request->query('from'), $request->query('to'));

        return view('admin.dashboard', [
            'proofsToReview' => OrderPayment::query()->where('status', PaymentProofStatus::Pending)->count(),
            'report' => $report,
            'today' => SalesReport::today(),
            'totals' => $report->totals(),
            'dailyRevenue' => $report->dailyRevenue(),
            'dailyOrders' => $report->dailyOrders(),
            'byCategory' => $report->revenueByCategory(),
            'sellThrough' => $report->sellThroughByCategory(),
            'stockHealth' => $report->stockHealth(),
            'topProducts' => $report->topProducts(),
            'statusCounts' => $report->ordersByStatus(),
            'newCustomers' => $report->newCustomers(),
            'recentOrders' => Order::query()->with('customer')->latest('placed_at')->limit(6)->get(),
            'lowStockProducts' => Inventory::tracking() ? Product::query()->active()->lowStock()->orderBy('stock')->limit(5)->get() : collect(),
            'stockTracking' => Inventory::tracking(),
        ]);
    }
}
