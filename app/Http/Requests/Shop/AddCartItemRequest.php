<?php

namespace App\Http\Requests\Shop;

use App\Models\Product;
use App\Models\ProductVariation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add an item to the cart. Only identifiers and a quantity are accepted; prices come from the
 * database.
 */
class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', Rule::exists(Product::class, 'id')->withoutTrashed()],
            'product_variation_id' => ['nullable', 'integer', Rule::exists(ProductVariation::class, 'id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.config('ecommerce.cart.max_quantity_per_line')],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || ! $this->filled('product_variation_id')) {
                    return;
                }

                $belongs = ProductVariation::query()
                    ->whereKey($this->integer('product_variation_id'))
                    ->where('product_id', $this->integer('product_id'))
                    ->exists();

                if (! $belongs) {
                    $validator->errors()->add('product_variation_id', 'The selected option does not belong to this product.');
                }
            },
        ];
    }
}
