<?php

namespace App\Http\Requests\Admin;

use App\Models\WidgetType;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A widget type's schema: which of the common fields (title, subtitle, content, image) are required,
 * its custom fields and, optionally, repeatable entries with their own fields. The key cannot change.
 */
class SaveWidgetTypeRequest extends FormRequest
{
    /**
     * Snake_case identifiers: type keys and field keys.
     */
    private const KEY_PATTERN = '/^[a-z][a-z0-9_]*$/';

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
        $type = $this->widgetType();

        return [
            'key' => $type
                ? ['sometimes', Rule::in([$type->key])]
                : ['required', 'string', 'max:50', 'regex:'.self::KEY_PATTERN, Rule::unique(WidgetType::class)],
            'label' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'is_active' => ['sometimes', 'boolean'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'required' => ['present', 'array'],
            'required.*' => ['string', 'distinct', Rule::in(array_keys(WidgetTypeRegistry::COMMON_FIELDS))],
            'fields' => ['present', 'array', 'max:30'],
            ...$this->fieldRules('fields'),
            'items' => ['nullable', 'array'],
            'items.label' => ['required_with:items', 'string', 'max:100'],
            'items.singular' => ['required_with:items', 'string', 'max:100'],
            'items.min' => ['required_with:items', 'integer', 'min:0', 'max:1000'],
            'items.max' => ['required_with:items', 'integer', 'min:1', 'max:1000', 'gte:items.min'],
            'items.fields' => ['required_with:items', 'array', 'min:1', 'max:30'],
            ...$this->fieldRules('items.fields'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.regex' => 'The key must start with a letter and contain only lowercase letters, numbers and underscores.',
            'key.in' => 'The key of an existing widget type cannot be changed.',
            'fields.*.key.regex' => 'Field keys must start with a letter and contain only lowercase letters, numbers and underscores.',
            'items.fields.*.key.regex' => 'Field keys must start with a letter and contain only lowercase letters, numbers and underscores.',
            'fields.*.key.distinct' => 'Each custom field needs its own key.',
            'items.fields.*.key.distinct' => 'Each entry field needs its own key.',
            'items.fields.required_with' => 'Add at least one field to the entries.',
            'items.fields.min' => 'Add at least one field to the entries.',
            'items.max.gte' => 'The maximum number of entries cannot be lower than the minimum.',
        ];
    }

    /**
     * Checks that span several fields: custom fields cannot reuse a common field's name, select fields
     * need distinct options, number limits must be in order, and image fields need a free "{key}_url".
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->checkFields($validator, 'fields', (array) $this->input('fields', []), reserved: array_keys(WidgetTypeRegistry::COMMON_FIELDS));

                if (is_array($this->input('items'))) {
                    $this->checkFields($validator, 'items.fields', (array) $this->input('items.fields', []), reserved: WidgetTypeRegistry::RESERVED_ITEM_KEYS);
                }
            },
        ];
    }

    /**
     * Treat "no items" sent as an empty value (or with the items switch off) as null.
     */
    protected function prepareForValidation(): void
    {
        foreach (['required', 'fields'] as $list) {
            if (blank($this->input($list))) {
                $this->merge([$list => []]);
            }
        }

        if (blank($this->input('items'))) {
            $this->merge(['items' => null]);
        }

        if (is_string($this->input('key'))) {
            $this->merge(['key' => Str::lower(trim($this->input('key')))]);
        }
    }

    /**
     * Rules for a list of field definitions at the given path.
     *
     * @return array<string, array<int, mixed>>
     */
    private function fieldRules(string $path): array
    {
        return [
            "{$path}.*" => ['array'],
            "{$path}.*.key" => ['required', 'string', 'max:50', 'regex:'.self::KEY_PATTERN, 'distinct'],
            "{$path}.*.label" => ['required', 'string', 'max:100'],
            "{$path}.*.type" => ['required', 'string', Rule::in(WidgetTypeRegistry::FIELD_TYPES)],
            "{$path}.*.required" => ['sometimes', 'boolean'],
            "{$path}.*.default" => ['nullable'],
            "{$path}.*.hint" => ['nullable', 'string', 'max:255'],
            "{$path}.*.options" => ["required_if:{$path}.*.type,select", 'array', 'max:50'],
            "{$path}.*.options.*.value" => ['required', 'string', 'max:100'],
            "{$path}.*.options.*.label" => ['required', 'string', 'max:100'],
            "{$path}.*.min" => ['nullable', 'integer'],
            "{$path}.*.max" => ['nullable', 'integer'],
        ];
    }

    /**
     * @param  array<int, mixed>  $fields
     * @param  list<string>  $reserved
     */
    private function checkFields(Validator $validator, string $path, array $fields, array $reserved = []): void
    {
        $keys = array_column(array_filter($fields, is_array(...)), 'key');

        foreach ($fields as $index => $field) {
            if (! is_array($field)) {
                continue;
            }

            $attribute = "{$path}.{$index}";

            if (in_array($field['key'], $reserved, true)) {
                $validator->errors()->add("{$attribute}.key", "“{$field['key']}” is already a common field or reserved; choose another key.");
            }

            if ($field['type'] === 'image' && in_array("{$field['key']}_url", $keys, true)) {
                $validator->errors()->add("{$attribute}.key", "Another field is named “{$field['key']}_url”, which holds this image's URL. Rename one of them.");
            }

            if ($field['type'] === 'select') {
                $values = array_column((array) ($field['options'] ?? []), 'value');

                if ($values === []) {
                    $validator->errors()->add("{$attribute}.options", 'A choice list needs at least one option.');
                } elseif (count($values) !== count(array_unique($values))) {
                    $validator->errors()->add("{$attribute}.options", 'Each option needs its own value.');
                }
            }

            if ($field['type'] === 'number' && isset($field['min'], $field['max']) && (int) $field['min'] > (int) $field['max']) {
                $validator->errors()->add("{$attribute}.max", 'The maximum cannot be lower than the minimum.');
            }
        }
    }

    private function widgetType(): ?WidgetType
    {
        $type = $this->route('widget_type');

        return $type instanceof WidgetType ? $type : null;
    }
}
