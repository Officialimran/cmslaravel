<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStockEntryRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Stock ledger and manual stock entries. Route permissions: inventory.view, inventory.adjust.
 */
class StockMovementController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * Filters: search, warehouse_id, type, product_id, product_variation_id, admin_id, direction (in|out), from, to.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $movements = StockMovement::query()
            ->with(['warehouse:id,name,code,deleted_at', 'admin:id,name'])
            ->filter($request->only(StockMovement::FILTERS))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 25))
            ->withQueryString();

        return StockMovementResource::collection($movements);
    }

    /**
     * Body: { type: stock_in|stock_out|adjustment, warehouse_id, reason, reference?, note?,
     * items: [{ product_id, product_variation_id?, quantity }] }. All lines are applied or none.
     */
    public function store(StoreStockEntryRequest $request): JsonResponse
    {
        $data = $request->validated();

        $movements = $this->inventory->recordBatch(
            Warehouse::query()->findOrFail($data['warehouse_id']),
            StockMovementType::from($data['type']),
            $this->inventory->resolveItems($data['items']),
            ['reason' => $data['reason'], 'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'admin' => $request->user(AuthGuard::Admin->value)],
        );

        return StockMovementResource::collection($movements->each->load(['warehouse', 'admin:id,name']))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
