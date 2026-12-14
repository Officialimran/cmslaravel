<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportFilterRequest;
use App\Models\Admin;
use App\Services\Reports\EcommerceDashboardService;
use Illuminate\Http\JsonResponse;

/**
 * Store dashboard figures. Route permission: ecommerce-dashboard.view.
 */
class EcommerceDashboardController extends Controller
{
    /**
     * Filters: from, to (Y-m-d; default the last 30 days), group (day|week|month|year).
     */
    public function __invoke(ReportFilterRequest $request, EcommerceDashboardService $dashboard): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user(AuthGuard::Admin->value);

        return response()->json(['data' => $dashboard->summary($request->period(), $admin)]);
    }
}
