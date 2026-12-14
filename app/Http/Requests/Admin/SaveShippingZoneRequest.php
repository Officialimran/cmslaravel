<?php

namespace App\Http\Requests\Admin;

use App\Enums\FreeShippingRequirement;
use App\Enums\ShippingMethodType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A shipping zone with its locations and its methods, saved together.
 */
class SaveShippingZoneRequest extends FormRequest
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
        $money = ['numeric', 'min:0', 'max:9999999999', 'decimal:0,2'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'locations' => ['required', 'array', 'min:1', 'max:200'],
            'locations.*.country' => ['required', 'string', 'size:2', 'alpha'],
            'locations.*.region' => ['nullable', 'string', 'max:100'],
            'methods' => ['nullable', 'array', 'max:20'],
            'methods.*.id' => ['nullable', 'integer'],
            'methods.*.type' => ['required', Rule::enum(ShippingMethodType::class)],
            'methods.*.name' => ['required', 'string', 'max:255'],
            'methods.*.description' => ['nullable', 'string', 'max:255'],
            'methods.*.delivery_estimate' => ['nullable', 'string', 'max:100'],
            'methods.*.cost' => ['nullable', ...$money],
            'methods.*.class_costs' => ['nullable', 'array'],
            'methods.*.class_costs.*' => ['nullable', ...$money],
            'methods.*.free_shipping_requirement' => ['nullable', Rule::enum(FreeShippingRequirement::class)],
            'methods.*.min_amount' => ['nullable', 'required_if:methods.*.free_shipping_requirement,min_amount,min_amount_or_coupon', ...$money],
            'methods.*.is_taxable' => ['sometimes', 'boolean'],
            'methods.*.is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'locations.required' => 'Add at least one location.',
            'methods.*.min_amount.required_if' => 'Enter the minimum order amount for this free shipping option.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'locations.*.country' => 'country',
            'locations.*.region' => 'region',
            'methods.*.type' => 'method type',
            'methods.*.name' => 'method name',
            'methods.*.cost' => 'cost',
            'methods.*.min_amount' => 'minimum amount',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('locations'))) {
            $this->merge(['locations' => array_map(
                fn (mixed $location): mixed => is_array($location) ? [...$location, 'country' => strtoupper(trim((string) ($location['country'] ?? '')))] : $location,
                $this->input('locations'),
            )]);
        }
    }
}
