<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStockTransferRequest;
use App\Http\Resources\StockTransferResource;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock transfers between warehouses. Route permissions: inventory.view, inventory.transfer.
 */
class StockTransferController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'warehouse_id']);
        $search = trim((string) ($filters['search'] ?? ''));
        $warehouseId = (int) ($filters['warehouse_id'] ?? 0);

        $transfers = StockTransfer::query()
            ->with(['fromWarehouse:id,name,code', 'toWarehouse:id,name,code', 'admin:id,name'])
            ->withCount('items')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('transfer_number', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhereHas('items', fn (Builder $query) => $query->where('product_name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))))
            ->when($warehouseId > 0, fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('from_warehouse_id', $warehouseId)->orWhere('to_warehouse_id', $warehouseId)))
            ->orderByDesc('transferred_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('StockTransfers/Index', [
            'transfers' => StockTransferResource::collection($transfers),
            'filters' => $filters,
            'warehouses' => Warehouse::query()->withTrashed()->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('StockTransfers/Create', [
            'warehouses' => Warehouse::query()->active()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'code', 'is_default']),
        ]);
    }

    public function store(StoreStockTransferRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $transfer = $this->inventory->transfer(
            Warehouse::query()->findOrFail($data['from_warehouse_id']),
            Warehouse::query()->findOrFail($data['to_warehouse_id']),
            $this->inventory->resolveItems($data['items']),
            ['reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'admin' => $request->user()],
        );

        $this->toast("Transfer {$transfer->transfer_number} completed.");

        return redirect()->route('admin.stock-transfers.show', $transfer);
    }

    public function show(Request $request, StockTransfer $stockTransfer): Response
    {
        return Inertia::render('StockTransfers/Show', [
            'transfer' => (new StockTransferResource($stockTransfer->load(['fromWarehouse', 'toWarehouse', 'admin:id,name', 'items'])))->resolve($request),
        ]);
    }
}
