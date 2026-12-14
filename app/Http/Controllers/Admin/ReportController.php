<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Reports\ReportExporter;
use App\Services\Reports\ReportPeriod;
use App\Services\Reports\ReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as DownloadResponse;

/**
 * Reports. Route permissions: reports.view (list, show), reports.export (CSV, Excel, PDF); each
 * report also needs access to the module it reports on.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Reports/Index', [
            'sections' => $this->reports->catalogue($this->admin($request)),
        ]);
    }

    /**
     * Filters: from, to (Y-m-d; default the last 30 days), group (day|week|month|year).
     */
    public function show(Request $request, string $report): Response
    {
        $this->authorizeReport($request, $report);
        $period = ReportPeriod::fromFilters($request->only(['from', 'to', 'group']));

        return Inertia::render('Reports/Show', [
            'report' => $this->reports->run($report, $period),
            'filters' => $period->toArray(),
            'currency' => config('ecommerce.currency'),
            'reports' => $this->reports->catalogue($this->admin($request)),
            'canExport' => $this->admin($request)->can(AdminPermission::ReportsExport->value),
        ]);
    }

    public function export(Request $request, ReportExporter $exporter, string $report, string $format): DownloadResponse
    {
        $this->authorizeReport($request, $report);
        abort_unless(in_array($format, ReportExporter::FORMATS, true), 404);

        return $exporter->download(
            $this->reports->run($report, ReportPeriod::fromFilters($request->only(['from', 'to', 'group']))),
            $format,
        );
    }

    private function authorizeReport(Request $request, string $report): void
    {
        abort_unless($this->reports->exists($report), 404);
        abort_unless($this->reports->allows($this->admin($request), $report), 403);
    }

    private function admin(Request $request): Admin
    {
        /** @var Admin */
        return $request->user(Admin::WEB_GUARD);
    }
}
