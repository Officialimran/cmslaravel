<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductVariation;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Rules for an "items" list of stock lines: [{product_id, product_variation_id, quantity}].
 *
 * A line is a simple product that tracks stock (no variation) or one variation of a variable
 * product. The same item may appear only once per request.
 */
trait ValidatesStockItems
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function stockItemRules(int $minimumQuantity = 1): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.config('ecommerce.max_stock_entry_items')],
            'items.*.product_id' => ['required', 'integer', Rule::exists(Product::class, 'id')->withoutTrashed()],
            'items.*.product_variation_id' => ['nullable', 'integer', Rule::exists(ProductVariation::class, 'id')],
            'items.*.quantity' => ['required', 'integer', "min:{$minimumQuantity}", 'max:10000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function stockItemAttributes(): array
    {
        return [
            'items.*.product_id' => 'product',
            'items.*.product_variation_id' => 'variation',
            'items.*.quantity' => 'quantity',
        ];
    }

    protected function validateStockItems(Validator $validator): void
    {
        $rows = $this->input('items') ?? [];
        $products = Product::query()->findMany(array_column($rows, 'product_id'))->keyBy('id');
        $variations = ProductVariation::query()->findMany(array_filter(array_column($rows, 'product_variation_id')))->keyBy('id');
        $seen = [];

        foreach ($rows as $index => $row) {
            $product = $products->get($row['product_id']);
            $variationId = $row['product_variation_id'] ?? null;
            $key = "{$row['product_id']}:".($variationId ?? 0);

            if ($product === null) {
                continue;
            }

            if ($product->type === ProductType::Variable && $variationId === null) {
                $validator->errors()->add("items.{$index}.product_variation_id", "Choose which variation of {$product->name}.");
            } elseif ($product->type === ProductType::Simple && $variationId !== null) {
                $validator->errors()->add("items.{$index}.product_variation_id", "{$product->name} has no variations.");
            } elseif ($product->type === ProductType::Simple && ! $product->manage_stock) {
                $validator->errors()->add("items.{$index}.product_id", "{$product->name} does not track stock. Turn on stock tracking first.");
            } elseif ($variationId !== null && $variations->get($variationId)?->product_id !== $product->id) {
                $validator->errors()->add("items.{$index}.product_variation_id", "This variation does not belong to {$product->name}.");
            }

            if (isset($seen[$key])) {
                $validator->errors()->add("items.{$index}.product_id", 'This item is already listed. Combine the quantities into one line.');
            }

            $seen[$key] = true;
        }
    }
}
