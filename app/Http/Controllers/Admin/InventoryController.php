<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\ProductCategory;
use App\Models\Warehouse;
use App\Services\InventoryReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Stock levels, alerts, the inventory report and its CSV export. Route permission: inventory.view.
 */
class InventoryController extends Controller
{
    public function __construct(private readonly InventoryReportService $reports) {}

    /**
     * Stock per item and warehouse. ?stock=low|out|alerts|in narrows to stock alerts.
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(InventoryReportService::FILTERS);

        return Inertia::render('Inventory/Index', [
            'items' => $this->paginated($this->reports->stockLevels($filters, $this->perPage($request, 25))),
            'filters' => $filters,
            'summary' => fn (): array => $this->reports->summary($filters),
            'warehouses' => $this->warehouseOptions(),
            'categories' => ProductCategory::treeOptions(),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'reasons' => config('ecommerce.stock_reasons'),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    /**
     * Sellable items for pickers, with stock in the given warehouse.
     */
    public function items(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->reports->searchItems(trim((string) $request->query('q', '')), $request->integer('warehouse_id') ?: null),
        ]);
    }

    public function report(Request $request): Response
    {
        $from = $this->date($request->query('from')) ?? now()->subDays(29);
        $to = $this->date($request->query('to')) ?? now();

        return Inertia::render('Inventory/Report', [
            'report' => $this->reports->report($from, $to),
            'summary' => $this->reports->summary(),
            'lowStock' => $this->reports->stockLevels(['stock' => 'alerts'], 10)->items(),
            'currency' => config('ecommerce.currency'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        return $this->reports->exportCsv($request->only(InventoryReportService::FILTERS));
    }

    /**
     * @return list<array{id: int, name: string, code: string, is_default: bool, status: int}>
     */
    private function warehouseOptions(): array
    {
        return Warehouse::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'code', 'is_default', 'status'])->toArray();
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return is_string($value) && $value !== '' ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
