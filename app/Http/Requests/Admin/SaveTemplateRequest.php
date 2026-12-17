<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;


use App\Models\Template;

class SaveTemplateRequest extends FormRequest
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
        $template = $this->route('template');

        return [
           'name' => ['required', 'string', 'max:255'],
           'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(Template::class)->ignore($template)],
           'description' => ['nullable', 'string', 'max:2000'],
           'status' => ['sometimes', 'boolean'],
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
