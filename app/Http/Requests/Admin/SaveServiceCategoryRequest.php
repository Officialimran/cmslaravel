<?php

namespace App\Http\Requests\Admin;

use App\Models\ServiceCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class SaveServiceCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var ServiceCategory|null $category */
        $category = $this->route('service_category');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(ServiceCategory::class)->ignore($category)],
            'description' => ['nullable', 'string'],
            'status' => ['required', 'integer', Rule::in([0, 1])],
            'image' => [
                'nullable',
                File::image()->types(['jpeg', 'png', 'webp'])->max(2 * 1024),
            ],
            'remove_image' => ['sometimes', 'boolean'],
        ];

    }

    /**
     * Derive a slug from the name when none was supplied.
     */
    protected function prepareForValidation(): void
    {
        if (blank($this->input('slug')) && filled($this->input('name'))) {
            $this->merge(['slug' => Str::slug($this->string('name'))]);
        }
    }
}
