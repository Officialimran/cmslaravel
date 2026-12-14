<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\InventoryReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stock levels. Route permission: inventory.view.
 */
class InventoryController extends Controller
{
    public function __construct(private readonly InventoryReportService $reports) {}

    /**
     * Filters: search, warehouse_id, category_id, brand_id, stock (in|low|out|alerts).
     * Each item carries its total and a per-warehouse breakdown ({warehouse_id: quantity}).
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(InventoryReportService::FILTERS);

        return response()->json([
            ...$this->paginated($this->reports->stockLevels($filters, $this->perPage($request, 25))),
            'summary' => $this->reports->summary($filters),
        ]);
    }
}
