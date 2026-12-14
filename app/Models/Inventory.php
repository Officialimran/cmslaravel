<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The stock of one sellable item (a simple product, or one variation of a variable product)
 * in one warehouse. Only changed through App\Services\InventoryService.
 */
#[Table('inventory')]
#[Fillable(['warehouse_id', 'product_id', 'product_variation_id', 'quantity'])]
class Inventory extends Model
{
    /**
     * Keep variation_key (part of the unique warehouse + item index) in step with the variation.
     */
    protected static function booted(): void
    {
        static::saving(function (Inventory $inventory): void {
            $inventory->variation_key = (int) ($inventory->product_variation_id ?? 0);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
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
}
