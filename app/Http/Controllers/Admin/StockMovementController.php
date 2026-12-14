<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StockMovementType;
use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStockEntryRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Stock movement history and manual stock entries (stock in / stock out / stock count).
 * Route permissions: inventory.view (history), inventory.adjust (entries).
 */
class StockMovementController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * Filters: see StockMovement::FILTERS (product_id / product_variation_id give an item's history).
     */
    public function index(Request $request): Response
    {
        $filters = $request->only(StockMovement::FILTERS);

        $movements = StockMovement::query()
            ->with(['warehouse:id,name,code,deleted_at', 'admin:id,name'])
            ->filter($filters)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request, 25))
            ->withQueryString();

        return Inertia::render('StockMovements/Index', [
            'movements' => StockMovementResource::collection($movements),
            'filters' => $filters,
            'warehouses' => Warehouse::query()->withTrashed()->orderBy('name')->get(['id', 'name', 'code']),
            'types' => collect(StockMovementType::cases())->map(fn (StockMovementType $type): array => ['value' => $type->value, 'label' => $type->label()])->all(),
            'admins' => Admin::query()->whereIn('id', StockMovement::query()->whereNotNull('admin_id')->distinct()->select('admin_id'))->orderBy('name')->get(['id', 'name']),
            'subject' => $this->subject($filters),
        ]);
    }

    public function create(Request $request): Response
    {
        $type = StockMovementType::tryFrom((string) $request->query('type'));

        return Inertia::render('StockMovements/Create', [
            'type' => in_array($type, StockMovementType::manual(), true) ? $type->value : StockMovementType::StockIn->value,
            'warehouses' => Warehouse::query()->active()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'code', 'is_default']),
            'reasons' => config('ecommerce.stock_reasons'),
        ]);
    }

    public function store(StoreStockEntryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $type = StockMovementType::from($data['type']);

        $movements = $this->inventory->recordBatch(
            Warehouse::query()->findOrFail($data['warehouse_id']),
            $type,
            $this->inventory->resolveItems($data['items']),
            ['reason' => $data['reason'], 'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'admin' => $request->user()],
        );

        $count = $movements->count();
        $this->toast($count === 0 ? 'Stock count matched; nothing changed.' : "{$type->label()} recorded for {$count} ".str('item')->plural($count).'.');

        return $request->boolean('stay') ? back() : redirect()->route('admin.stock-movements.index');
    }

    /**
     * The product / variation whose history is being shown, for the page heading.
     *
     * @param  array<string, mixed>  $filters
     * @return array{product_id: int, name: string, variation: string|null}|null
     */
    private function subject(array $filters): ?array
    {
        $variation = (int) ($filters['product_variation_id'] ?? 0) > 0 ? ProductVariation::query()->with('product')->find((int) $filters['product_variation_id']) : null;
        $product = $variation?->product ?? ((int) ($filters['product_id'] ?? 0) > 0 ? Product::query()->withTrashed()->find((int) $filters['product_id']) : null);

        return $product ? ['product_id' => $product->id, 'name' => $product->name, 'variation' => $variation?->label()] : null;
    }
}
