<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * One entry of the append-only stock ledger. Product name, variation label and SKU are
 * snapshots taken when the movement happened.
 */
#[Fillable([
    'warehouse_id', 'product_id', 'product_variation_id', 'product_name', 'variation_label', 'sku',
    'type', 'quantity', 'balance_after', 'reason', 'reference', 'stock_transfer_id', 'admin_id', 'note',
])]
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    /**
     * Query parameters understood by the filter scope.
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'warehouse_id', 'type', 'product_id', 'product_variation_id', 'admin_id', 'from', 'to', 'direction'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<ProductVariation, $this>
     */
    public function variation(): BelongsTo
    {
        return $this->belongsTo(ProductVariation::class, 'product_variation_id');
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    /**
     * @return BelongsTo<StockTransfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    /**
     * The record that caused the movement (an order, a return…), when there is one.
     *
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  Builder<StockMovement>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                ->where('product_name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")))
            ->when((int) ($filters['warehouse_id'] ?? 0), fn (Builder $query, int $id) => $query->where('warehouse_id', $id))
            ->when(StockMovementType::tryFrom((string) ($filters['type'] ?? '')), fn (Builder $query, StockMovementType $type) => $query->where('type', $type))
            ->when((int) ($filters['product_id'] ?? 0), fn (Builder $query, int $id) => $query->where('product_id', $id))
            ->when((int) ($filters['product_variation_id'] ?? 0), fn (Builder $query, int $id) => $query->where('product_variation_id', $id))
            ->when((int) ($filters['admin_id'] ?? 0), fn (Builder $query, int $id) => $query->where('admin_id', $id))
            ->when(($filters['direction'] ?? '') === 'in', fn (Builder $query) => $query->where('quantity', '>', 0))
            ->when(($filters['direction'] ?? '') === 'out', fn (Builder $query) => $query->where('quantity', '<', 0))
            ->when(self::parseDate($filters['from'] ?? null), fn (Builder $query, Carbon $date) => $query->where('created_at', '>=', $date->startOfDay()))
            ->when(self::parseDate($filters['to'] ?? null), fn (Builder $query, Carbon $date) => $query->where('created_at', '<=', $date->endOfDay()));
    }

    private static function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
