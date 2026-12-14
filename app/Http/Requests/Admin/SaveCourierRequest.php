<?php

namespace App\Http\Requests\Admin;

use App\Models\Courier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveCourierRequest extends FormRequest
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
        /** @var Courier|null $courier */
        $courier = $this->route('courier');

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', Rule::unique(Courier::class)->ignore($courier)],
            'phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            // Not the url rule: the {tracking} placeholder is not valid in a URL until it is filled in.
            'tracking_url' => ['nullable', 'string', 'max:255', 'starts_with:http://,https://', 'not_regex:/\s/', 'regex:/\{tracking\}/'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tracking_url.regex' => 'Put {tracking} where the tracking number goes in the address.',
            'tracking_url.starts_with' => 'The tracking address must start with http:// or https://.',
            'tracking_url.not_regex' => 'The tracking address cannot contain spaces.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => Str::slug((string) ($this->input('code') ?: $this->input('name')), '_')]);
    }
}
