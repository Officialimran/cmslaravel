<?php

namespace App\Http\Requests\Admin;

use App\Models\ProductCategory;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Create or update a product category. A category cannot become its own ancestor.
 */
class SaveProductCategoryRequest extends FormRequest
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
        /** @var ProductCategory|null $category */
        $category = $this->route('product_category');

        return [
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists(ProductCategory::class, 'id'),
                function (string $attribute, mixed $value, Closure $fail) use ($category): void {
                    if ($category && in_array((int) $value, $category->selfAndDescendantIds(), true)) {
                        $fail('A category cannot be placed inside itself or one of its sub-categories.');
                    }
                },
            ],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(ProductCategory::class)->ignore($category)],
            'description' => ['nullable', 'string', 'max:5000'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_keyword' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'position' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'status' => ['required', 'integer', Rule::in([0, 1])],
            'image' => ['nullable', File::image()->types(['jpeg', 'png', 'webp'])->max(2 * 1024)],
            'icon' => ['nullable', File::image()->types(['jpeg', 'png', 'webp'])->max(512)],
            'remove_image' => ['sometimes', 'boolean'],
            'remove_icon' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (blank($this->input('slug')) && filled($this->input('name'))) {
            $this->merge(['slug' => Str::slug($this->string('name'))]);
        }

        if ($this->input('parent_id') === '') {
            $this->merge(['parent_id' => null]);
        }
    }
}
