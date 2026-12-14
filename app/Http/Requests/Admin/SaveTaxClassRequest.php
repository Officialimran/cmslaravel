<?php

namespace App\Http\Requests\Admin;

use App\Models\TaxClass;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A tax class. Its slug is fixed once created, because products refer to it.
 */
class SaveTaxClassRequest extends FormRequest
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
        $creating = $this->route('tax_class') === null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => $creating ? ['required', 'string', 'max:30', 'alpha_dash', Rule::unique(TaxClass::class)] : ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->route('tax_class') === null) {
            $this->merge(['slug' => Str::slug((string) ($this->input('slug') ?: $this->input('name')))]);
        }
    }
}
