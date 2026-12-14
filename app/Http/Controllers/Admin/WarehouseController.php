<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\FlashesToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveWarehouseRequest;
use App\Http\Resources\WarehouseResource;
use App\Models\Warehouse;
use App\Services\WarehouseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Warehouse management pages. Route permissions: warehouses.{view,create,update,delete}.
 */
class WarehouseController extends Controller
{
    use FlashesToasts;

    public function __construct(private readonly WarehouseService $warehouses) {}

    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'status']);

        $warehouses = Warehouse::query()
            ->withSum('inventory as units', 'quantity')
            ->withCount(['inventory as items_count' => fn (Builder $query) => $query->where('quantity', '>', 0)])
            ->filter($filters)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return Inertia::render('Warehouses/Index', [
            'warehouses' => WarehouseResource::collection($warehouses),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Warehouses/Form', ['warehouse' => null]);
    }

    public function store(SaveWarehouseRequest $request): RedirectResponse
    {
        $this->warehouses->create($request->validated());
        $this->toast('Warehouse created.');

        return redirect()->route('admin.warehouses.index');
    }

    public function edit(Request $request, Warehouse $warehouse): Response
    {
        return Inertia::render('Warehouses/Form', [
            'warehouse' => (new WarehouseResource($warehouse))->resolve($request),
        ]);
    }

    public function update(SaveWarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $this->warehouses->update($warehouse, $request->validated());
        $this->toast('Warehouse updated.');

        return redirect()->route('admin.warehouses.index');
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        $this->warehouses->delete($warehouse);
        $this->toast('Warehouse deleted.');

        return back();
    }
}
