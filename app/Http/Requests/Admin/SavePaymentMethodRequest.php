<?php

namespace App\Http\Requests\Admin;

use App\Models\PaymentMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A payment method. Its code and gateway are fixed once created, because orders refer to them.
 */
class SavePaymentMethodRequest extends FormRequest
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
        $creating = $this->route('payment_method') === null;
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,2'];

        return [
            'code' => $creating ? ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', Rule::unique(PaymentMethod::class)] : ['prohibited'],
            'gateway' => $creating ? ['required', 'string', Rule::in(array_keys(config('ecommerce.payment_gateways', [])))] : ['prohibited'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'customer_reference' => ['sometimes', 'boolean'],
            'collect_on_delivery' => ['sometimes', 'boolean'],
            'min_order_amount' => $money,
            'max_order_amount' => [...$money, 'gte:min_order_amount'],
            'is_active' => ['sometimes', 'boolean'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['max_order_amount.gte' => 'The maximum must be at least the minimum order amount.'];
    }

    protected function prepareForValidation(): void
    {
        if ($this->route('payment_method') === null) {
            $this->merge(['code' => Str::slug((string) ($this->input('code') ?: $this->input('name')), '_')]);
        }
    }
}
