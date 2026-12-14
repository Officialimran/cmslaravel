<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Product;
use App\Models\ProductVariation;

/**
 * To staff: an item fell to its low stock level, or ran out.
 */
class StockAlertNotification extends StoreNotification
{
    public function __construct(Product $product, ?ProductVariation $variation, int $quantity)
    {
        $item = $variation !== null ? "{$product->name} ({$variation->label()})" : $product->name;
        $sku = $variation?->sku ?? $product->sku;
        $out = $quantity <= 0;

        parent::__construct(
            event: NotificationEvent::StockAlert,
            title: $out ? "Out of stock: {$item}" : "Low stock: {$item}",
            message: $out
                ? "{$item} has run out of stock."
                : "{$item} is down to {$quantity} ".str('unit')->plural($quantity)." (alert level {$product->lowStockThreshold()}).",
            lines: $sku ? ["SKU: {$sku}"] : [],
            adminUrl: route('admin.products.edit', $product),
            meta: ['product_id' => $product->id, 'product_variation_id' => $variation?->id, 'quantity' => $quantity, 'out_of_stock' => $out],
        );
    }
}
