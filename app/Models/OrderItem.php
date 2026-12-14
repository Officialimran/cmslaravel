<?php

namespace App\Models;

use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * One line of an order with the prices, discount and cost that applied when it was placed.
 */
#[Fillable([
    'order_id', 'product_id', 'product_variation_id', 'product_name', 'sku', 'variation_label', 'color_name', 'color_code',
    'size', 'image_path', 'quantity', 'backordered_quantity', 'regular_price', 'discount_type', 'discount_value',
    'discount_amount', 'unit_price', 'cost_price', 'line_subtotal', 'line_discount', 'line_total', 'coupon_discount', 'tax_class',
    'tax_label', 'tax_rate', 'tax_amount',
])]
class OrderItem extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'backordered_quantity' => 'integer',
            'regular_price' => 'decimal:2',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'line_subtotal' => 'decimal:2',
            'line_discount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'coupon_discount' => 'decimal:2',
            'tax_rate' => 'decimal:4',
            'tax_amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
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
     * @return HasMany<ReturnRequestItem, $this>
     */
    public function returnItems(): HasMany
    {
        return $this->hasMany(ReturnRequestItem::class);
    }

    /**
     * What the customer paid for the whole line after the coupon, including tax: the amount
     * refunds of this line are measured against.
     */
    public function paidTotal(bool $pricesIncludeTax): string
    {
        $total = bcsub((string) $this->line_total, (string) $this->coupon_discount, 2);

        return $pricesIncludeTax ? $total : bcadd($total, (string) $this->tax_amount, 2);
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->image_path
            ? Storage::disk(config('cms.media_disk'))->url($this->image_path)
            : null);
    }
}
