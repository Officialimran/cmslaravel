<?php

namespace App\Http\Requests\Admin;

use App\Enums\AddressType;
use App\Http\Requests\Concerns\ValidatesAddress;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or update a saved address of a customer (admin panel and customer account API).
 */
class SaveCustomerAddressRequest extends FormRequest
{
    use ValidatesAddress;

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
            'type' => ['required', Rule::enum(AddressType::class)],
            'label' => ['nullable', 'string', 'max:50'],
            ...$this->addressRules('', 'required', true),
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->addressAttributes();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['country' => strtoupper((string) ($this->input('country') ?: 'BD'))]);
    }
}
