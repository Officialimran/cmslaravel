<?php

namespace App\Services;

use App\Enums\AdminPermission;
use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Enums\StockStatus;
use App\Exceptions\ActionNotAllowedException;
use App\Exceptions\InsufficientStockException;
use App\Models\Admin;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Notifications\StockAlertNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The only way stock changes.
 *
 * - Every change runs in a database transaction and locks the affected inventory row
 *   (SELECT … FOR UPDATE), so concurrent changes are serialised and stock can never go negative.
 * - Every change appends a StockMovement with the resulting warehouse balance, the reason,
 *   reference, admin and snapshots of the product name, variation and SKU.
 * - After a change the item's total (variation quantity / simple product stock quantity) is
 *   recalculated from all warehouses and the product's stock status is refreshed.
 *
 * Items are a simple product (variation null) or one variation of a variable product.
 *
 * @phpstan-type MovementContext array{reason?: string|null, reference?: string|null, note?: string|null, admin?: Admin|null, transfer?: StockTransfer|null, source?: Model|null}
 * @phpstan-type StockItem array{product: Product, variation: ProductVariation|null, quantity: int}
 */
class InventoryService
{
    public function __construct(private readonly StoreNotifier $notifier) {}

    /**
     * The warehouse that receives stock entered on the product form: the one flagged as default,
     * else the first active one, else a newly created "Main Warehouse".
     */
    public function defaultWarehouse(): Warehouse
    {
        return Warehouse::query()->active()->orderByDesc('is_default')->orderBy('id')->first()
            ?? Warehouse::query()->create(['name' => 'Main Warehouse', 'code' => 'MAIN', 'is_default' => true, 'status' => 1]);
    }

    /**
     * Add (positive) or remove (negative) stock of one item in one warehouse.
     *
     * @param  MovementContext  $context
     *
     * @throws InsufficientStockException when the warehouse does not hold enough stock.
     */
    public function record(Warehouse $warehouse, Product $product, ?ProductVariation $variation, int $delta, StockMovementType $type, array $context = []): StockMovement
    {
        $this->assertStockable($product, $variation);

        return DB::transaction(fn (): StockMovement => $this->apply($warehouse, $product, $variation, $delta, $type, $context));
    }

    /**
     * @param  MovementContext  $context
     */
    public function stockIn(Warehouse $warehouse, Product $product, ?ProductVariation $variation, int $quantity, array $context = []): StockMovement
    {
        return $this->record($warehouse, $product, $variation, $this->positive($quantity), StockMovementType::StockIn, $context);
    }

    /**
     * @param  MovementContext  $context
     */
    public function stockOut(Warehouse $warehouse, Product $product, ?ProductVariation $variation, int $quantity, array $context = []): StockMovement
    {
        return $this->record($warehouse, $product, $variation, -$this->positive($quantity), StockMovementType::StockOut, $context);
    }

    /**
     * Set the counted quantity of an item in a warehouse (stock take). Records the difference as an
     * adjustment; returns null when the count already matches.
     *
     * @param  MovementContext  $context
     */
    public function setCount(Warehouse $warehouse, Product $product, ?ProductVariation $variation, int $counted, array $context = []): ?StockMovement
    {
        $this->assertStockable($product, $variation);

        if ($counted < 0) {
            throw new InvalidArgumentException('A stock count cannot be negative.');
        }

        return DB::transaction(function () use ($warehouse, $product, $variation, $counted, $context): ?StockMovement {
            $row = $this->lockRow($warehouse, $product, $variation);
            $delta = $counted - $row->quantity;

            return $delta === 0 ? null : $this->apply($warehouse, $product, $variation, $delta, StockMovementType::Adjustment, $context);
        });
    }

    /**
     * Bring an item's total across all warehouses to the given quantity (used by the product form).
     * The difference is applied to the default warehouse; when stock has to come out and the default
     * warehouse does not hold enough, the change is refused.
     *
     * @param  MovementContext  $context
     *
     * @throws InsufficientStockException
     */
    public function setTotal(Product $product, ?ProductVariation $variation, int $desired, array $context = []): ?StockMovement
    {
        $this->assertStockable($product, $variation);

        return DB::transaction(function () use ($product, $variation, $desired, $context): ?StockMovement {
            $warehouse = $this->defaultWarehouse();
            $this->lockRow($warehouse, $product, $variation);

            $current = (int) $this->itemQuery($product, $variation)->lockForUpdate()->get(['quantity'])->sum('quantity');
            $delta = max(0, $desired) - $current;

            return $delta === 0 ? null : $this->apply($warehouse, $product, $variation, $delta, StockMovementType::Adjustment, $context);
        });
    }

    /**
     * Record several items of one manual movement type (stock in, stock out or a stock count) in a
     * single transaction: either every line is applied or none is.
     *
     * @param  list<StockItem>  $items  For adjustments "quantity" is the counted quantity.
     * @param  MovementContext  $context
     * @return Collection<int, StockMovement>
     *
     * @throws ValidationException keyed "items.{index}.quantity" when a line lacks stock.
     */
    public function recordBatch(Warehouse $warehouse, StockMovementType $type, array $items, array $context = []): Collection
    {
        if (! in_array($type, StockMovementType::manual(), true)) {
            throw new InvalidArgumentException("{$type->value} movements cannot be recorded by hand.");
        }

        $this->assertWarehouseActive($warehouse);

        return DB::transaction(function () use ($warehouse, $type, $items, $context): Collection {
            $movements = collect();

            foreach ($this->inLockOrder($items) as $index => $item) {
                try {
                    $movement = match ($type) {
                        StockMovementType::StockIn => $this->stockIn($warehouse, $item['product'], $item['variation'], $item['quantity'], $context),
                        StockMovementType::StockOut => $this->stockOut($warehouse, $item['product'], $item['variation'], $item['quantity'], $context),
                        default => $this->setCount($warehouse, $item['product'], $item['variation'], $item['quantity'], $context),
                    };
                } catch (InsufficientStockException $exception) {
                    throw ValidationException::withMessages(["items.{$index}.quantity" => $exception->getMessage()]);
                }

                if ($movement !== null) {
                    $movements->push($movement);
                }
            }

            return $movements;
        });
    }

    /**
     * Move stock between two warehouses. All lines succeed or none do.
     *
     * @param  list<StockItem>  $items
     * @param  array{reference?: string|null, note?: string|null, admin?: Admin|null}  $context
     *
     * @throws ValidationException keyed "items.{index}.quantity" when the source lacks stock.
     */
    public function transfer(Warehouse $from, Warehouse $to, array $items, array $context = []): StockTransfer
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'Choose a different destination warehouse.']);
        }

        $this->assertWarehouseActive($from);
        $this->assertWarehouseActive($to);

        return DB::transaction(function () use ($from, $to, $items, $context): StockTransfer {
            $transfer = StockTransfer::query()->create([
                'transfer_number' => 'TRF-PENDING-'.uniqid(),
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'admin_id' => ($context['admin'] ?? null)?->id,
                'reference' => $context['reference'] ?? null,
                'note' => $context['note'] ?? null,
                'transferred_at' => now(),
            ]);
            $transfer->forceFill(['transfer_number' => sprintf('TRF-%06d', $transfer->id)])->save();

            $movementContext = [...$context, 'transfer' => $transfer, 'reference' => $transfer->transfer_number];
            [$first, $second] = $from->id < $to->id ? [$from, $to] : [$to, $from];
            $total = 0;

            foreach ($this->inLockOrder($items) as $index => $item) {
                ['product' => $product, 'variation' => $variation, 'quantity' => $quantity] = $item;
                $this->assertStockable($product, $variation);
                $quantity = $this->positive($quantity);

                // Lock both rows in warehouse-id order so opposite transfers cannot deadlock.
                $this->lockRow($first, $product, $variation);
                $this->lockRow($second, $product, $variation);

                try {
                    $this->apply($from, $product, $variation, -$quantity, StockMovementType::TransferOut, $movementContext);
                } catch (InsufficientStockException $exception) {
                    throw ValidationException::withMessages(["items.{$index}.quantity" => $exception->getMessage()]);
                }

                $this->apply($to, $product, $variation, $quantity, StockMovementType::TransferIn, $movementContext);

                $transfer->items()->create([
                    'product_id' => $product->id,
                    'product_variation_id' => $variation?->id,
                    'product_name' => $product->name,
                    'variation_label' => $variation?->label(),
                    'sku' => $variation?->sku ?? $product->sku,
                    'quantity' => $quantity,
                ]);
                $total += $quantity;
            }

            $transfer->forceFill(['total_quantity' => $total])->save();

            return $transfer;
        });
    }

    /**
     * Take an item's stock to zero in every warehouse (a variation being removed, or a product
     * switching between simple and variable), so the ledger explains where the stock went.
     *
     * @param  MovementContext  $context
     */
    public function clearItem(Product $product, ?ProductVariation $variation, array $context = []): void
    {
        DB::transaction(function () use ($product, $variation, $context): void {
            $rows = $this->itemQuery($product, $variation)->where('quantity', '>', 0)->orderBy('warehouse_id')->lockForUpdate()->get();

            foreach ($rows as $row) {
                $this->apply($row->warehouse, $product, $variation, -$row->quantity, StockMovementType::Adjustment, $context);
            }
        });
    }

    /**
     * Take sold stock of an item from the active warehouses: the default warehouse first, then
     * the others holding the most. All of the item's rows are locked first, so two checkouts
     * can never sell the same unit.
     *
     * @param  bool  $allowShortfall  Backorders: sell what is in stock and leave the rest owing.
     * @param  MovementContext  $context
     * @return int The quantity taken from stock (less than requested only when backordering).
     *
     * @throws InsufficientStockException when the stock is short and backorders are not allowed.
     */
    public function deductForSale(Product $product, ?ProductVariation $variation, int $quantity, bool $allowShortfall, array $context = []): int
    {
        $this->assertStockable($product, $variation);
        $quantity = $this->positive($quantity);

        return DB::transaction(function () use ($product, $variation, $quantity, $allowShortfall, $context): int {
            $rows = $this->itemQuery($product, $variation)
                ->whereHas('warehouse', fn ($query) => $query->where('status', 1)->whereNull('deleted_at'))
                ->with('warehouse')
                ->orderBy('warehouse_id')
                ->lockForUpdate()
                ->get();

            $available = (int) $rows->sum('quantity');

            if ($available < $quantity && ! $allowShortfall) {
                throw new InsufficientStockException($this->itemLabel($product, $variation), 'stock', $available, $quantity);
            }

            $default = $this->defaultWarehouse();
            $remaining = min($quantity, $available);
            $rows = $rows->where('quantity', '>', 0)
                ->sortBy(fn (Inventory $row): array => [$row->warehouse_id === $default->id ? 0 : 1, -$row->quantity, $row->warehouse_id]);

            foreach ($rows as $row) {
                if ($remaining === 0) {
                    break;
                }

                $take = min($remaining, $row->quantity);
                $this->apply($row->warehouse, $product, $variation, -$take, StockMovementType::Sale, $context);
                $remaining -= $take;
            }

            return min($quantity, $available);
        });
    }

    /**
     * Put returned units of an item back into stock, into the warehouses the source (an order)
     * took them from, never more than is still out. Recorded as customer returns against the
     * source, so a later release of the order cannot put the same units back twice.
     *
     * @param  MovementContext  $context
     * @return int Units put back.
     */
    public function restockReturn(Model $source, Product $product, ?ProductVariation $variation, int $quantity, array $context = []): int
    {
        if ($quantity < 1 || ($product->type === ProductType::Simple && ! $product->manage_stock)) {
            return 0;
        }

        return DB::transaction(function () use ($source, $product, $variation, $quantity, $context): int {
            $outstanding = StockMovement::query()
                ->where('source_type', $source->getMorphClass())
                ->where('source_id', $source->getKey())
                ->where('product_id', $product->id)
                ->when($variation, fn ($query) => $query->where('product_variation_id', $variation->id), fn ($query) => $query->whereNull('product_variation_id'))
                ->selectRaw('warehouse_id, SUM(quantity) as net')
                ->groupBy('warehouse_id')
                ->havingRaw('SUM(quantity) < 0')
                ->orderBy('net')
                ->get();

            $warehouses = Warehouse::query()->withTrashed()->findMany($outstanding->pluck('warehouse_id'))->keyBy('id');
            $remaining = $quantity;

            foreach ($outstanding as $row) {
                if ($remaining === 0) {
                    break;
                }

                $units = min($remaining, abs((int) $row->net));
                $this->apply($warehouses->get($row->warehouse_id), $product, $variation, $units, StockMovementType::Return, [...$context, 'source' => $source]);
                $remaining -= $units;
            }

            return $quantity - $remaining;
        });
    }

    /**
     * Put back everything a source (an order) took from stock, into the warehouses it came from.
     * Safe to call twice: only the stock still out is returned.
     *
     * @param  MovementContext  $context
     * @return int Units returned to stock.
     */
    public function releaseFor(Model $source, array $context = []): int
    {
        return DB::transaction(function () use ($source, $context): int {
            $outstanding = StockMovement::query()
                ->where('source_type', $source->getMorphClass())
                ->where('source_id', $source->getKey())
                ->whereNotNull('product_id')
                ->selectRaw('warehouse_id, product_id, product_variation_id, SUM(quantity) as net')
                ->groupBy('warehouse_id', 'product_id', 'product_variation_id')
                ->havingRaw('SUM(quantity) < 0')
                ->orderBy('product_id')
                ->orderBy('product_variation_id')
                ->orderBy('warehouse_id')
                ->get();

            $products = Product::query()->withTrashed()->findMany($outstanding->pluck('product_id')->unique())->keyBy('id');
            $variations = ProductVariation::query()->findMany($outstanding->pluck('product_variation_id')->filter()->unique())->keyBy('id');
            $warehouses = Warehouse::query()->withTrashed()->findMany($outstanding->pluck('warehouse_id')->unique())->keyBy('id');
            $released = 0;

            foreach ($outstanding as $row) {
                $product = $products->get($row->product_id);
                $variation = $row->product_variation_id ? $variations->get($row->product_variation_id) : null;

                // A variation that was deleted since the sale has nowhere to return to.
                if ($product === null || ($row->product_variation_id && $variation === null)) {
                    continue;
                }

                $units = abs((int) $row->net);
                $this->apply($warehouses->get($row->warehouse_id), $product, $variation, $units, StockMovementType::Cancellation, [...$context, 'source' => $source]);
                $released += $units;
            }

            return $released;
        });
    }

    /**
     * Stock of an item in one warehouse.
     */
    public function availableIn(Warehouse $warehouse, Product $product, ?ProductVariation $variation): int
    {
        return (int) $this->itemQuery($product, $variation)->where('warehouse_id', $warehouse->id)->value('quantity');
    }

    /**
     * Recalculate the stored stock status from current totals. Products that do not manage stock
     * keep the status chosen by the admin.
     */
    public function refreshStockStatus(Product $product): void
    {
        if (! $product->isVariable() && ! $product->manage_stock) {
            return;
        }

        $quantity = $product->isVariable()
            ? (int) ProductVariation::query()->where('product_id', $product->id)->sum('quantity')
            : (int) $product->stock_quantity;

        $status = match (true) {
            $quantity > 0 => StockStatus::InStock,
            $product->backorders->allowsBackorders() => StockStatus::OnBackorder,
            default => StockStatus::OutOfStock,
        };

        if ($product->stock_status !== $status) {
            $product->forceFill(['stock_status' => $status])->saveQuietly();
        }
    }

    /**
     * Resolve validated item rows (product_id / product_variation_id / quantity) into models.
     *
     * @param  list<array{product_id: int, product_variation_id?: int|null, quantity: int|string}>  $rows
     * @return list<StockItem>
     */
    public function resolveItems(array $rows): array
    {
        $products = Product::query()->withTrashed()->findMany(array_column($rows, 'product_id'))->keyBy('id');
        $variations = ProductVariation::query()->findMany(array_filter(array_column($rows, 'product_variation_id')))->keyBy('id');

        return array_map(fn (array $row): array => [
            'product' => $products->get($row['product_id']),
            'variation' => isset($row['product_variation_id']) ? $variations->get($row['product_variation_id']) : null,
            'quantity' => (int) $row['quantity'],
        ], array_values($rows));
    }

    /**
     * The change itself. Must run inside a transaction.
     *
     * @param  MovementContext  $context
     */
    private function apply(Warehouse $warehouse, Product $product, ?ProductVariation $variation, int $delta, StockMovementType $type, array $context): StockMovement
    {
        $row = $this->lockRow($warehouse, $product, $variation);
        $balance = $row->quantity + $delta;

        if ($balance < 0) {
            throw new InsufficientStockException($this->itemLabel($product, $variation), $warehouse->name, $row->quantity, abs($delta));
        }

        $row->forceFill(['quantity' => $balance])->save();

        $movement = new StockMovement([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'product_variation_id' => $variation?->id,
            'product_name' => $product->name,
            'variation_label' => $variation?->label(),
            'sku' => $variation?->sku ?? $product->sku,
            'type' => $type,
            'quantity' => $delta,
            'balance_after' => $balance,
            'reason' => $context['reason'] ?? null,
            'reference' => $context['reference'] ?? null,
            'stock_transfer_id' => ($context['transfer'] ?? null)?->id,
            'admin_id' => ($context['admin'] ?? null)?->id,
            'note' => $context['note'] ?? null,
        ]);

        if (($context['source'] ?? null) instanceof Model) {
            $movement->source()->associate($context['source']);
        }

        $movement->save();

        $this->syncTotals($product, $variation, $delta, $type);

        return $movement;
    }

    /**
     * Lock (creating when missing) the inventory row of an item in a warehouse.
     */
    private function lockRow(Warehouse $warehouse, Product $product, ?ProductVariation $variation): Inventory
    {
        $query = fn () => $this->itemQuery($product, $variation)->where('warehouse_id', $warehouse->id);

        $row = $query()->lockForUpdate()->first();

        if ($row === null) {
            Inventory::query()->createOrFirst([
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'product_variation_id' => $variation?->id,
            ], ['quantity' => 0]);

            $row = $query()->lockForUpdate()->firstOrFail();
        }

        return $row->setRelation('warehouse', $warehouse);
    }

    /**
     * Copy the item's total across warehouses onto the variation / simple product and refresh the
     * product's stock status. Staff are alerted when the change takes the item down to its low
     * stock level or out of stock.
     */
    private function syncTotals(Product $product, ?ProductVariation $variation, int $delta, StockMovementType $type): void
    {
        $total = (int) $this->itemQuery($product, $variation)->sum('quantity');
        $previous = $total - $delta;
        $threshold = $product->lowStockThreshold();

        // A transfer takes stock out of one warehouse before adding it to the other: not a real drop.
        if ($delta < 0 && $type !== StockMovementType::TransferOut && $previous > 0 && ($total <= 0 || ($previous > $threshold && $total <= $threshold))) {
            $this->notifier->staff(AdminPermission::InventoryView, new StockAlertNotification($product, $variation, $total));
        }

        if ($variation !== null) {
            $variation->forceFill(['quantity' => $total])->saveQuietly();
        } else {
            $product->forceFill(['stock_quantity' => $total])->saveQuietly();
        }

        $this->refreshStockStatus($product);
    }

    /**
     * @return Builder<Inventory>
     */
    private function itemQuery(Product $product, ?ProductVariation $variation): Builder
    {
        return Inventory::query()
            ->where('product_id', $product->id)
            ->when($variation, fn ($query) => $query->where('product_variation_id', $variation->id), fn ($query) => $query->whereNull('product_variation_id'));
    }

    private function assertStockable(Product $product, ?ProductVariation $variation): void
    {
        if ($variation !== null && $variation->product_id !== $product->id) {
            throw new InvalidArgumentException('The variation does not belong to the product.');
        }

        if ($product->type === ProductType::Variable && $variation === null) {
            throw new InvalidArgumentException("Stock of {$product->name} is kept per variation; choose a variation.");
        }

        if ($product->type === ProductType::Simple && $variation !== null) {
            throw new InvalidArgumentException("{$product->name} is a simple product and has no variations.");
        }

        if ($product->type === ProductType::Simple && ! $product->manage_stock) {
            throw new InvalidArgumentException("{$product->name} does not track stock.");
        }
    }

    private function assertWarehouseActive(Warehouse $warehouse): void
    {
        if (! $warehouse->isActive() || $warehouse->trashed()) {
            throw new ActionNotAllowedException("{$warehouse->name} is inactive. Activate it before moving stock.");
        }
    }

    private function positive(int $quantity): int
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('The quantity must be at least 1.');
        }

        return $quantity;
    }

    /**
     * Process items in a stable order (product, then variation) so concurrent batches lock rows in
     * the same sequence. Keys keep the caller's original line index for error messages.
     *
     * @param  list<StockItem>  $items
     * @return array<int, StockItem>
     */
    private function inLockOrder(array $items): array
    {
        uasort($items, fn (array $a, array $b): int => [$a['product']->id, $a['variation']?->id ?? 0] <=> [$b['product']->id, $b['variation']?->id ?? 0]);

        return $items;
    }

    private function itemLabel(Product $product, ?ProductVariation $variation): string
    {
        return $variation ? "{$product->name} ({$variation->label()})" : $product->name;
    }
}
