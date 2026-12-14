<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\ValidatesStockItems;
use App\Models\Warehouse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Move stock from one active warehouse to another.
 */
class StoreStockTransferRequest extends FormRequest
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
        $activeWarehouse = Rule::exists(Warehouse::class, 'id')->where('status', 1)->withoutTrashed();

        return [
            'from_warehouse_id' => ['required', 'integer', $activeWarehouse],
            'to_warehouse_id' => ['required', 'integer', 'different:from_warehouse_id', $activeWarehouse],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:1000'],
            ...$this->stockItemRules(),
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
        return [
            'from_warehouse_id' => 'source warehouse',
            'to_warehouse_id' => 'destination warehouse',
            ...$this->stockItemAttributes(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_warehouse_id.different' => 'Choose a different destination warehouse.',
            'items.required' => 'Add at least one product.',
        ];
    }
}
