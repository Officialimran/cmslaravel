<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReportFilterRequest;
use App\Models\Admin;
use App\Services\Reports\ReportExporter;
use App\Services\Reports\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports. Route permissions: reports.view (list, show), reports.export (download); each report
 * also needs access to the module it reports on.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    /**
     * The reports the admin may open, by section.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->catalogue($this->admin($request))]);
    }

    /**
     * Filters: from, to (Y-m-d; default the last 30 days), group (day|week|month|year).
     */
    public function show(ReportFilterRequest $request, string $report): JsonResponse
    {
        $this->authorizeReport($request, $report);

        return response()->json(['data' => $this->reports->run($report, $request->period())]);
    }

    /**
     * Download as ?format=csv|xlsx|pdf (default csv), with the same filters as show.
     */
    public function export(ReportFilterRequest $request, ReportExporter $exporter, string $report): Response
    {
        $this->authorizeReport($request, $report);

        return $exporter->download($this->reports->run($report, $request->period()), $request->validated('format', 'csv'));
    }

    private function authorizeReport(Request $request, string $report): void
    {
        abort_unless($this->reports->exists($report), 404, 'Report not found.');
        abort_unless($this->reports->allows($this->admin($request), $report), 403, 'You may not view this report.');
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(AuthGuard::Admin->value);
    }
}
