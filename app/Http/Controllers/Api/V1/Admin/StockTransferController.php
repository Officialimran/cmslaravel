<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AuthGuard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStockTransferRequest;
use App\Http\Resources\StockTransferResource;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Stock transfers. Route permissions: inventory.view, inventory.transfer.
 */
class StockTransferController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $transfers = StockTransfer::query()
            ->with(['fromWarehouse:id,name,code', 'toWarehouse:id,name,code', 'admin:id,name'])
            ->withCount('items')
            ->when($request->integer('warehouse_id'), fn ($query, int $id) => $query->where(fn ($query) => $query->where('from_warehouse_id', $id)->orWhere('to_warehouse_id', $id)))
            ->orderByDesc('transferred_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return StockTransferResource::collection($transfers);
    }

    /**
     * Body: { from_warehouse_id, to_warehouse_id, reference?, note?, items: [{ product_id, product_variation_id?, quantity }] }.
     */
    public function store(StoreStockTransferRequest $request): JsonResponse
    {
        $data = $request->validated();

        $transfer = $this->inventory->transfer(
            Warehouse::query()->findOrFail($data['from_warehouse_id']),
            Warehouse::query()->findOrFail($data['to_warehouse_id']),
            $this->inventory->resolveItems($data['items']),
            ['reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'admin' => $request->user(AuthGuard::Admin->value)],
        );

        return (new StockTransferResource($transfer->load(['fromWarehouse', 'toWarehouse', 'admin:id,name', 'items'])))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(StockTransfer $stockTransfer): StockTransferResource
    {
        return new StockTransferResource($stockTransfer->load(['fromWarehouse', 'toWarehouse', 'admin:id,name', 'items']));
    }
}
