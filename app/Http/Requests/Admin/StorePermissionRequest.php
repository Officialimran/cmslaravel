<?php

namespace App\Http\Requests\Admin;

use App\Enums\AuthGuard;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePermissionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'guard_name' => ['required', Rule::enum(AuthGuard::class)],
            'name' => [
                'required', 'string', 'max:100',
                'regex:/^[a-z][a-z0-9_-]*\.[a-z][a-z0-9_-]*$/',
                Rule::unique('permissions', 'name')->where('guard_name', $this->input('guard_name')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'Permission names must use the "module.action" format, e.g. "pages.view".',
        ];
    }
}
