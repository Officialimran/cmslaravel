<?php

namespace App\Http\Requests\Admin;

use App\Enums\PostStatus;
use App\Http\Requests\Concerns\ValidatesWidgets;
use App\Models\Category;
use App\Models\Post;
use App\Services\ContentSanitizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Create (POST) or update a post. Sent as multipart/form-data so images can be
 * attached; updates use POST with `_method=PUT` because PHP does not parse
 * multipart bodies on real PUT requests.
 *
 * `widgets` (optional): the post's ordered widgets, see ValidatesWidgets.
 */
class SavePostRequest extends FormRequest
{
    use ValidatesWidgets;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $post = $this->routePost();

        return [
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(Post::class)->ignore($post)],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'body' => ['required', 'string', 'max:1000000'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists(Category::class, 'id')],
            'status' => ['required', Rule::enum(PostStatus::class)],
            'published_at' => ['nullable', 'date'],
            'thumbnail' => [
                'nullable',
                File::image()->types(['jpeg', 'png', 'webp'])->max(2 * 1024)
                    ->dimensions(Rule::dimensions()->maxWidth(4000)->maxHeight(4000)),
            ],
            'cover_image' => [
                'nullable',
                File::image()->types(['jpeg', 'png', 'webp'])->max(5 * 1024)
                    ->dimensions(Rule::dimensions()->maxWidth(6000)->maxHeight(6000)),
            ],
            'remove_thumbnail' => ['sometimes', 'boolean'],
            'remove_cover_image' => ['sometimes', 'boolean'],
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
            'body.required' => 'The post body cannot be empty.',
            'cover_image.dimensions' => 'The cover image may be at most 6000×6000px.',
            ...$this->widgetMessages(),
        ];
    }

    /**
     * Derive a slug from the title when none was supplied, treat an editor that only contains
     * empty markup (e.g. "<p></p>") as empty, and decode a JSON-encoded widget list.
     */
    protected function prepareForValidation(): void
    {
        if (blank($this->input('slug')) && filled($this->input('title'))) {
            $this->merge(['slug' => Str::slug($this->string('title'))]);
        }

        if (is_string($this->input('body')) && ContentSanitizer::isBlank($this->input('body'))) {
            $this->merge(['body' => '']);
        }

        $this->prepareWidgets();
    }

    private function routePost(): ?Post
    {
        $post = $this->route('post');

        return $post instanceof Post ? $post : null;
    }

    protected function widgetOwner(): ?Model
    {
        return $this->routePost();
    }
}
