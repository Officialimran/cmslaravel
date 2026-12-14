<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Reports\EcommerceDashboardService;
use App\Services\Reports\ReportPeriod;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Store dashboard: sales, revenue, profit, orders, products, customers and stock for a date range.
 * Route permission: ecommerce-dashboard.view.
 */
class EcommerceDashboardController extends Controller
{
    /**
     * Filters: from, to (Y-m-d; default the last 30 days), group (day|week|month|year).
     */
    public function __invoke(Request $request, EcommerceDashboardService $dashboard): Response
    {
        /** @var Admin $admin */
        $admin = $request->user(Admin::WEB_GUARD);
        $period = ReportPeriod::fromFilters($request->only(['from', 'to', 'group']));

        return Inertia::render('Ecommerce/Dashboard', [
            'summary' => $dashboard->summary($period, $admin),
            'filters' => $period->toArray(),
            'currency' => config('ecommerce.currency'),
        ]);
    }
}
