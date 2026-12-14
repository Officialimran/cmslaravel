<?php

namespace App\Services;

use App\Enums\ProductType;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Read side of inventory: stock levels per item and warehouse, alert counts, valuation and
 * movement summaries. Everything is computed with SQL aggregates over the inventory table.
 *
 * An "item" is a simple product that tracks stock or one variation of a variable product.
 */
class InventoryReportService
{
    /**
     * Query parameters understood by stockLevels().
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'warehouse_id', 'category_id', 'brand_id', 'stock'];

    /**
     * One row per item with its total (or the selected warehouse's) quantity, paginated, plus a
     * per-warehouse breakdown for the rows on the page.
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function stockLevels(array $filters, int $perPage): LengthAwarePaginator
    {
        $page = $this->itemsQuery($filters)
            ->orderBy('products.name')
            ->orderBy('product_variations.color_name')
            ->orderBy('product_variations.size')
            ->paginate($perPage)
            ->withQueryString();

        $breakdown = $this->warehouseBreakdown(collect($page->items()));

        return $page->through(fn (object $row): array => $this->presentItem($row, $breakdown));
    }

    /**
     * Counters for the stock level page (respecting the warehouse filter only).
     *
     * @param  array<string, mixed>  $filters
     * @return array{items: int, units: int, low_stock: int, out_of_stock: int, cost_value: string, retail_value: string}
     */
    public function summary(array $filters = []): array
    {
        $threshold = (int) config('ecommerce.low_stock_threshold');
        $items = $this->itemsQuery(array_intersect_key($filters, ['warehouse_id' => true]));

        $totals = DB::query()->fromSub($items, 'items')->selectRaw(
            'COUNT(*) as items, COALESCE(SUM(total_quantity), 0) as units,
             SUM(CASE WHEN total_quantity > 0 AND total_quantity <= COALESCE(low_stock_threshold, ?) THEN 1 ELSE 0 END) as low_stock,
             SUM(CASE WHEN total_quantity = 0 THEN 1 ELSE 0 END) as out_of_stock,
             COALESCE(SUM(total_quantity * COALESCE(cost_price, 0)), 0) as cost_value,
             COALESCE(SUM(total_quantity * COALESCE(variation_price, regular_price, 0)), 0) as retail_value',
            [$threshold],
        )->first();

        return [
            'items' => (int) $totals->items,
            'units' => (int) $totals->units,
            'low_stock' => (int) $totals->low_stock,
            'out_of_stock' => (int) $totals->out_of_stock,
            'cost_value' => number_format((float) $totals->cost_value, 2, '.', ''),
            'retail_value' => number_format((float) $totals->retail_value, 2, '.', ''),
        ];
    }

    /**
     * Per-warehouse stock and value, plus movement totals by type for a date range.
     *
     * @return array{warehouses: list<array<string, mixed>>, movements: list<array{type: string, label: string, entries: int, units: int}>, from: string, to: string}
     */
    public function report(Carbon $from, Carbon $to): array
    {
        $warehouses = Warehouse::query()
            ->withTrashed()
            ->leftJoin('inventory', 'inventory.warehouse_id', '=', 'warehouses.id')
            ->leftJoin('products', 'products.id', '=', 'inventory.product_id')
            ->leftJoin('product_variations', 'product_variations.id', '=', 'inventory.product_variation_id')
            ->groupBy('warehouses.id')
            ->orderByDesc('warehouses.is_default')
            ->orderBy('warehouses.name')
            ->selectRaw('warehouses.id, warehouses.name, warehouses.code, warehouses.status, warehouses.is_default, warehouses.deleted_at,
                SUM(CASE WHEN inventory.quantity > 0 THEN 1 ELSE 0 END) as items,
                COALESCE(SUM(inventory.quantity), 0) as units,
                COALESCE(SUM(inventory.quantity * COALESCE(products.cost_price, 0)), 0) as cost_value,
                COALESCE(SUM(inventory.quantity * COALESCE(product_variations.price, products.regular_price, 0)), 0) as retail_value')
            ->get()
            ->filter(fn (Warehouse $warehouse): bool => $warehouse->deleted_at === null || (int) $warehouse->units > 0)
            ->map(fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'name' => $warehouse->name,
                'code' => $warehouse->code,
                'status' => (int) $warehouse->status,
                'is_default' => (bool) $warehouse->is_default,
                'items' => (int) $warehouse->items,
                'units' => (int) $warehouse->units,
                'cost_value' => number_format((float) $warehouse->cost_value, 2, '.', ''),
                'retail_value' => number_format((float) $warehouse->retail_value, 2, '.', ''),
            ])
            ->values()
            ->all();

        $movements = StockMovement::query()
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->groupBy('type')
            ->selectRaw('type, COUNT(*) as entries, COALESCE(SUM(quantity), 0) as units')
            ->get()
            ->map(fn (StockMovement $movement): array => [
                'type' => $movement->type->value,
                'label' => $movement->type->label(),
                'entries' => (int) $movement->entries,
                'units' => (int) $movement->units,
            ])
            ->sortBy('label')
            ->values()
            ->all();

        return ['warehouses' => $warehouses, 'movements' => $movements, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    /**
     * CSV of every item's stock per warehouse (respecting the list filters).
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportCsv(array $filters): StreamedResponse
    {
        $warehouses = Warehouse::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']);

        return response()->streamDownload(function () use ($filters, $warehouses): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Product', 'Variation', 'SKU', ...$warehouses->pluck('name')->all(), 'Total', 'Low stock alert at', 'Cost price', 'Selling price', 'Stock value (cost)']);

            $this->itemsQuery(array_diff_key($filters, ['warehouse_id' => true]))
                ->orderBy('products.name')
                ->orderBy('product_variations.color_name')
                ->orderBy('product_variations.size')
                ->chunk(500, function (Collection $rows) use ($out, $warehouses): void {
                    $breakdown = $this->warehouseBreakdown($rows);

                    foreach ($rows as $row) {
                        $item = $this->presentItem($row, $breakdown);
                        fputcsv($out, [
                            $item['product_name'],
                            $item['variation_label'] ?? '',
                            $item['sku'] ?? '',
                            ...$warehouses->map(fn (Warehouse $warehouse): int => $item['warehouses'][$warehouse->id] ?? 0)->all(),
                            $item['quantity'],
                            $item['low_stock_threshold'],
                            $item['cost_price'] ?? '',
                            $item['price'] ?? '',
                            number_format($item['quantity'] * (float) ($item['cost_price'] ?? 0), 2, '.', ''),
                        ]);
                    }
                });

            fclose($out);
        }, 'inventory-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Aggregated item rows: one per simple product / variation.
     *
     * @param  array<string, mixed>  $filters
     */
    private function itemsQuery(array $filters): QueryBuilder
    {
        $filters = array_filter($filters, is_scalar(...));
        $threshold = (int) config('ecommerce.low_stock_threshold');
        $warehouseId = (int) ($filters['warehouse_id'] ?? 0);
        $search = trim((string) ($filters['search'] ?? ''));
        $category = (int) ($filters['category_id'] ?? 0) > 0 ? ProductCategory::query()->find((int) $filters['category_id']) : null;

        return DB::table('inventory')
            ->join('products', 'products.id', '=', 'inventory.product_id')
            ->leftJoin('product_variations', 'product_variations.id', '=', 'inventory.product_variation_id')
            ->whereNull('products.deleted_at')
            ->where(fn (QueryBuilder $query) => $query
                ->where(fn (QueryBuilder $query) => $query->where('products.type', ProductType::Variable->value)->whereNotNull('inventory.product_variation_id'))
                ->orWhere(fn (QueryBuilder $query) => $query->where('products.type', ProductType::Simple->value)->where('products.manage_stock', true)->whereNull('inventory.product_variation_id')))
            ->when($warehouseId > 0, fn (QueryBuilder $query) => $query->where('inventory.warehouse_id', $warehouseId))
            ->when($search !== '', fn (QueryBuilder $query) => $query->where(fn (QueryBuilder $query) => $query
                ->where('products.name', 'like', "%{$search}%")
                ->orWhere('products.sku', 'like', "%{$search}%")
                ->orWhere('product_variations.sku', 'like', "%{$search}%")))
            ->when((int) ($filters['brand_id'] ?? 0), fn (QueryBuilder $query, int $brandId) => $query->where('products.brand_id', $brandId))
            ->when($category, fn (QueryBuilder $query, ProductCategory $category) => $query->whereExists(fn (QueryBuilder $query) => $query
                ->from('product_category_product')
                ->whereColumn('product_category_product.product_id', 'products.id')
                ->whereIn('product_category_product.product_category_id', $category->selfAndDescendantIds())))
            ->groupBy('products.id', 'product_variations.id')
            ->select([
                'products.id as product_id', 'product_variations.id as variation_id', 'products.name as product_name', 'products.type',
                'products.sku as product_sku', 'products.featured_image_path', 'products.low_stock_threshold', 'products.cost_price', 'products.regular_price',
                'product_variations.sku as variation_sku', 'product_variations.color_name', 'product_variations.color_code', 'product_variations.size',
                'product_variations.price as variation_price',
                DB::raw('SUM(inventory.quantity) as total_quantity'),
            ])
            ->when(($filters['stock'] ?? '') === 'out', fn (QueryBuilder $query) => $query->havingRaw('SUM(inventory.quantity) = 0'))
            ->when(($filters['stock'] ?? '') === 'low', fn (QueryBuilder $query) => $query->havingRaw('SUM(inventory.quantity) > 0 AND SUM(inventory.quantity) <= COALESCE(products.low_stock_threshold, ?)', [$threshold]))
            ->when(($filters['stock'] ?? '') === 'alerts', fn (QueryBuilder $query) => $query->havingRaw('SUM(inventory.quantity) <= COALESCE(products.low_stock_threshold, ?)', [$threshold]))
            ->when(($filters['stock'] ?? '') === 'in', fn (QueryBuilder $query) => $query->havingRaw('SUM(inventory.quantity) > COALESCE(products.low_stock_threshold, ?)', [$threshold]));
    }

    /**
     * Quantity per warehouse for the given item rows: "productId:variationId" => [warehouseId => qty].
     *
     * @param  Collection<int, object>  $rows
     * @return array<string, array<int, int>>
     */
    private function warehouseBreakdown(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        return Inventory::query()
            ->whereIn('product_id', $rows->pluck('product_id')->unique())
            ->get(['product_id', 'product_variation_id', 'warehouse_id', 'quantity'])
            ->groupBy(fn (Inventory $row): string => $row->product_id.':'.($row->product_variation_id ?? 0))
            ->map(fn (Collection $group): array => $group->pluck('quantity', 'warehouse_id')->map(fn ($quantity): int => (int) $quantity)->all())
            ->all();
    }

    /**
     * @param  array<string, array<int, int>>  $breakdown
     * @return array<string, mixed>
     */
    private function presentItem(object $row, array $breakdown): array
    {
        $quantity = (int) $row->total_quantity;
        $threshold = $row->low_stock_threshold !== null ? (int) $row->low_stock_threshold : (int) config('ecommerce.low_stock_threshold');

        return [
            'key' => $row->product_id.':'.($row->variation_id ?? 0),
            'product_id' => (int) $row->product_id,
            'product_variation_id' => $row->variation_id !== null ? (int) $row->variation_id : null,
            'product_name' => $row->product_name,
            'variation_label' => $row->variation_id !== null ? "{$row->color_name} / {$row->size}" : null,
            'color_code' => $row->color_code,
            'sku' => $row->variation_sku ?? $row->product_sku,
            'image_url' => $row->featured_image_path ? Storage::disk(config('cms.media_disk'))->url($row->featured_image_path) : null,
            'quantity' => $quantity,
            'low_stock_threshold' => $threshold,
            'stock_state' => match (true) {
                $quantity === 0 => 'out',
                $quantity <= $threshold => 'low',
                default => 'in',
            },
            'cost_price' => $row->cost_price,
            'price' => $row->variation_price ?? $row->regular_price,
            'warehouses' => $breakdown[$row->product_id.':'.($row->variation_id ?? 0)] ?? [],
        ];
    }

    /**
     * Sellable items matching a search, for the item pickers of stock entries and transfers.
     *
     * @return list<array<string, mixed>>
     */
    public function searchItems(string $search, ?int $warehouseId, int $limit = 25): array
    {
        $products = Product::query()
            ->where(fn (Builder $query) => $query->where('type', ProductType::Variable)->orWhere('manage_stock', true))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhereHas('variations', fn (Builder $query) => $query->where('sku', 'like', "%{$search}%"))))
            ->with(['variations', 'inventory'])
            ->orderBy('name')
            ->limit($limit)
            ->get();

        $items = [];

        foreach ($products as $product) {
            $rows = $product->isVariable() ? $product->variations : collect([null]);

            foreach ($rows as $variation) {
                $inventory = $product->inventory->where('product_variation_id', $variation?->id);
                $sku = $variation->sku ?? $product->sku;

                if ($search !== '' && $variation !== null && ! str_contains(mb_strtolower($product->name.' '.$product->sku), mb_strtolower($search)) && ! str_contains(mb_strtolower($sku), mb_strtolower($search))) {
                    continue;
                }

                $items[] = [
                    'key' => $product->id.':'.($variation->id ?? 0),
                    'product_id' => $product->id,
                    'product_variation_id' => $variation?->id,
                    'product_name' => $product->name,
                    'variation_label' => $variation?->label(),
                    'color_code' => $variation?->color_code,
                    'sku' => $sku,
                    'image_url' => $product->featured_image_url,
                    'total' => (int) $inventory->sum('quantity'),
                    'available' => $warehouseId ? (int) $inventory->where('warehouse_id', $warehouseId)->sum('quantity') : null,
                ];

                if (count($items) >= $limit) {
                    return $items;
                }
            }
        }

        return $items;
    }
}
