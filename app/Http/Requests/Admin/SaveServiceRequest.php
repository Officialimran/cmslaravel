<?php

namespace App\Http\Requests\Admin;

use App\Enums\ServiceStatus;
use App\Http\Requests\Concerns\ValidatesWidgets;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\ContentSanitizer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * Create (POST) or update a service. Sent as multipart/form-data so images can be
 * attached; updates use POST with `_method=PUT` because PHP does not parse
 * multipart bodies on real PUT requests.
 *
 * `widgets` (optional): the service's ordered widgets, see ValidatesWidgets.
 */
class SaveServiceRequest extends FormRequest
{
    use ValidatesWidgets;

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
        $service = $this->widgetOwner();

        return [
            'title' => ['required', 'string', 'max:255'],
            'subheading' => ['nullable', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(Service::class)->ignore($service)],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'content' => ['required', 'string', 'max:1000000'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'distinct', Rule::exists(ServiceCategory::class, 'id')],
            'published_at' => ['nullable', 'date'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_trending' => ['sometimes', 'boolean'],
            'is_home' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::enum(ServiceStatus::class)],
            'thumbnail' => [
                'nullable',
                File::image()->types(['jpeg', 'png', 'webp'])->max(2 * 1024),
            ],
            'cover' => [
                'nullable',
                File::image()->types(['jpeg', 'png', 'webp'])->max(3 * 1024),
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
            'content.required' => 'The service content cannot be empty.',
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
        $service = $this->route('service');

        return $service instanceof Service ? $service : null;
    }
}
