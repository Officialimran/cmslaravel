<?php

namespace App\Http\Requests\Admin;

use App\Enums\BlogStatus;
use App\Http\Requests\Concerns\ValidatesWidgets;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Services\ContentSanitizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Create (POST) or update a blog. Sent as multipart/form-data so images can be
 * attached; updates use POST with `_method=PUT` because PHP does not parse
 * multipart bodies on real PUT requests.
 *
 * `widgets` (optional): the blog's ordered widgets, see ValidatesWidgets.
 */
class SaveBlogRequest extends FormRequest
{
    use ValidatesWidgets;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $blog = $this->widgetOwner();

        return [
            'title' => ['required', 'string', 'max:255'],
            'subheading' => ['nullable', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(Blog::class)->ignore($blog)],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'content' => ['required', 'string', 'max:1000000'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists(BlogCategory::class, 'id')],
            'published_at' => ['nullable', 'date'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_trending' => ['sometimes', 'boolean'],
            'is_home' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::enum(BlogStatus::class)],
            'thumbnail' => [
                'nullable',
                File::image()->types(['jpeg', 'png', 'webp'])->max(2 * 1024)
                    ->dimensions(Rule::dimensions()->maxWidth(4000)->maxHeight(4000)),
            ],
            'cover' => [
                'nullable',
                File::image()->types(['jpeg', 'png', 'webp'])->max(5 * 1024)
                    ->dimensions(Rule::dimensions()->maxWidth(6000)->maxHeight(6000)),
            ],
            'remove_thumbnail' => ['sometimes', 'boolean'],
            'remove_cover' => ['sometimes', 'boolean'],
            ...$this->widgetRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->widgetAttributes();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content.required' => 'The blog content cannot be empty.',
            'cover.dimensions' => 'The cover image may be at most 6000×6000px.',
            'category_ids.*.exists' => 'One of the selected categories no longer exists.',
            'category_ids.*.distinct' => 'A category can only be selected once.',
            ...$this->widgetMessages(),
        ];
    }

    /**
     * Derive a slug from the title when none was supplied, treat an editor that only contains
     * empty markup (e.g. "<p></p>") as empty, and prepare the widget list.
     */
    protected function prepareForValidation(): void
    {
        if (blank($this->input('slug')) && filled($this->input('title'))) {
            $this->merge(['slug' => Str::slug($this->string('title'))]);
        }

        if (is_string($this->input('content')) && ContentSanitizer::isBlank($this->input('content'))) {
            $this->merge(['content' => '']);
        }

        $this->prepareWidgets();
    }

    protected function widgetOwner(): ?Model
    {
        $blog = $this->route('blog');

        return $blog instanceof Blog ? $blog : null;
    }
}
