<?php

namespace App\Http\Requests\Admin;

use App\Enums\ShipmentStatus;
use App\Models\Courier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or edit a shipment. A courier from the list or a courier name is needed; the initial
 * status is only used when creating.
 */
class SaveShipmentRequest extends FormRequest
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
            'courier_id' => ['nullable', 'integer', Rule::exists(Courier::class, 'id')],
            'courier_name' => ['required_without:courier_id', 'nullable', 'string', 'max:255'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', Rule::enum(ShipmentStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['courier_id' => 'courier'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['courier_name.required_without' => 'Choose a courier or enter its name.'];
    }
}
