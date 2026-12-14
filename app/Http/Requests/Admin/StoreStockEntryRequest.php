<?php

namespace App\Http\Requests\Admin;

use App\Enums\StockMovementType;
use App\Http\Requests\Concerns\ValidatesStockItems;
use App\Models\Warehouse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Record stock received (stock_in), removed (stock_out) or counted (adjustment) in one warehouse.
 * For adjustments each line's quantity is the counted quantity, so zero is allowed.
 */
class StoreStockEntryRequest extends FormRequest
{
    use ValidatesStockItems;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $type = (string) $this->input('type');

        return [
            'type' => ['required', Rule::in(array_map(fn (StockMovementType $type): string => $type->value, StockMovementType::manual()))],
            'warehouse_id' => ['required', 'integer', Rule::exists(Warehouse::class, 'id')->where('status', 1)->withoutTrashed()],
            'reason' => ['required', 'string', Rule::in(config("ecommerce.stock_reasons.{$type}", []))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
            ...$this->stockItemRules($type === StockMovementType::Adjustment->value ? 0 : 1),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty()) {
                    $this->validateStockItems($validator);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->stockItemAttributes();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'warehouse_id.exists' => 'Choose an active warehouse.',
            'items.required' => 'Add at least one product.',
        ];
    }
}
