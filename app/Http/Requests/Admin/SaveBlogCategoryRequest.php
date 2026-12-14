<?php

namespace App\Http\Requests\Admin;

use App\Enums\BlogStatus;
use App\Models\BlogCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Create (POST) or update a blog category. Sent as multipart/form-data when an
 * image is attached; such updates use POST with `_method=PUT` because PHP does
 * not parse multipart bodies on real PUT requests.
 */
class SaveBlogCategoryRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var BlogCategory|null $category */
        $category = $this->route('blog_category');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(BlogCategory::class)->ignore($category)],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::enum(BlogStatus::class)],
            'image' => [
                'nullable',
                File::image()->types(['jpeg', 'png', 'webp'])->max(2 * 1024)
                    ->dimensions(Rule::dimensions()->maxWidth(4000)->maxHeight(4000)),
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
