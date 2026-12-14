<?php

namespace App\Services\Widgets;

use App\Models\MediaFile;
use App\Models\WidgetType;
use App\Rules\MenuUrl;
use App\Services\ContentSanitizer;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The widget types managed in the admin panel (the widget_types table), in the normalized
 * shape the admin panel and the API expose them in, and what widgets built from them derive
 * from their schemas: validation rules and normalized (cast, defaulted, sanitized) values.
 *
 * Every type has the four common fields (title, subtitle, content, image); it adds its own
 * custom fields and, optionally, a repeatable list of entries with their own fields.
 *
 * Definitions are loaded once and kept until a type changes (WidgetType flushes them).
 *
 * @phpstan-type WidgetFieldOption array{value: string, label: string}
 * @phpstan-type WidgetField array{key: string, label: string, type: string, required: bool, default: mixed, hint: string|null, options: list<WidgetFieldOption>, min: int|null, max: int|null}
 * @phpstan-type WidgetItems array{label: string, singular: string, min: int, max: int, fields: list<WidgetField>}
 * @phpstan-type WidgetTypeDefinition array{id: int, key: string, label: string, description: string, icon: string, is_active: bool, required: list<string>, common_fields: list<WidgetField>, fields: list<WidgetField>, items: WidgetItems|null}
 */
class WidgetTypeRegistry
{
    /**
     * The common fields every widget type has: key => [label, kind].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const COMMON_FIELDS = [
        'title' => ['Title', 'text'],
        'subtitle' => ['Subtitle', 'text'],
        'content' => ['Content', 'richtext'],
        'image' => ['Image', 'image'],
    ];

    /**
     * Value kinds a custom or entry field can have.
     *
     * @var list<string>
     */
    public const FIELD_TYPES = ['text', 'textarea', 'richtext', 'image', 'url', 'number', 'boolean', 'select'];

    /**
     * Entry field keys with a meaning of their own: the entry id ("{image}_url" previews are checked separately).
     *
     * @var list<string>
     */
    public const RESERVED_ITEM_KEYS = ['id'];

    /**
     * @var array<string, WidgetTypeDefinition>|null
     */
    private ?array $definitions = null;

    public function __construct(private readonly ContentSanitizer $sanitizer) {}

    /**
     * Every widget type (active or not) in display order, keyed by its key.
     *
     * @return array<string, WidgetTypeDefinition>
     */
    public function all(): array
    {
        return $this->definitions ??= WidgetType::query()
            ->orderBy('position')
            ->orderBy('label')
            ->get()
            ->mapWithKeys(fn (WidgetType $type): array => [$type->key => $this->normalizeDefinition($type)])
            ->all();
    }

    /**
     * Forget the loaded definitions (called whenever a widget type changes).
     */
    public function flush(): void
    {
        $this->definitions = null;
    }

    /**
     * Active types only, in display order (as the public API lists them).
     *
     * @return list<WidgetTypeDefinition>
     */
    public function active(): array
    {
        return array_values(array_filter($this->all(), fn (array $type): bool => $type['is_active']));
    }

    /**
     * The type's definition, or null when the type is not (or no longer) configured.
     *
     * @return WidgetTypeDefinition|null
     */
    public function find(?string $type): ?array
    {
        return $type !== null ? ($this->all()[$type] ?? null) : null;
    }

    /**
     * Keys of the types new widgets can be created with.
     *
     * @return list<string>
     */
    public function activeKeys(): array
    {
        return array_column($this->active(), 'key');
    }

    /**
     * Validation rules for one widget of the given type, whose input is at `$prefix` (e.g. "widgets.0.").
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(string $type, string $prefix): array
    {
        $definition = $this->find($type);

        if ($definition === null) {
            return [];
        }

        $rules = [];

        foreach ($definition['common_fields'] as $field) {
            $rules[$prefix.$field['key']] = $this->fieldRules($field);
        }

        $rules[$prefix.'fields'] = ['nullable', 'array'];

        foreach ($definition['fields'] as $field) {
            $rules["{$prefix}fields.{$field['key']}"] = $this->fieldRules($field);
        }

        $items = $definition['items'];

        if ($items === null) {
            $rules[$prefix.'items'] = ['nullable', 'array'];

            return $rules;
        }

        $rules[$prefix.'items'] = [$items['min'] > 0 ? 'required' : 'nullable', 'array', "min:{$items['min']}", "max:{$items['max']}"];
        $rules[$prefix.'items.*'] = ['array'];
        $rules[$prefix.'items.*.id'] = ['nullable', 'string', 'max:64'];

        foreach ($items['fields'] as $field) {
            $rules["{$prefix}items.*.{$field['key']}"] = $this->fieldRules($field);
        }

        return $rules;
    }

    /**
     * Readable names for validation messages ("widgets.0.fields.name" => "name (Testimonial widget 1)").
     *
     * @param  array<string, mixed>  $input  The widget's input.
     * @return array<string, string>
     */
    public function attributes(string $type, string $prefix, string $widget, array $input): array
    {
        $definition = $this->find($type);

        if ($definition === null) {
            return [];
        }

        $name = fn (array $field): string => Str::lower($field['label'])." ({$widget})";
        $attributes = [$prefix.'items' => Str::lower($definition['items']['label'] ?? 'entries')." ({$widget})"];

        foreach ($definition['common_fields'] as $field) {
            $attributes[$prefix.$field['key']] = $name($field);
        }

        foreach ($definition['fields'] as $field) {
            $attributes["{$prefix}fields.{$field['key']}"] = $name($field);
        }

        foreach (array_keys((array) ($input['items'] ?? [])) as $index) {
            foreach ($definition['items']['fields'] ?? [] as $field) {
                $position = is_int($index) ? $index + 1 : $index;
                $attributes["{$prefix}items.{$index}.{$field['key']}"] = Str::lower($field['label'])." of {$definition['items']['singular']} {$position} ({$widget})";
            }
        }

        return $attributes;
    }

    /**
     * Keys of the rich text values of a widget of the type: the common content, rich text custom
     * fields ("fields.{key}") and entry fields ("items.{key}"); for blank-editor handling.
     *
     * @return list<string>
     */
    public function richTextKeys(string $type): array
    {
        $definition = $this->find($type);
        $keys = ['content'];

        foreach ($definition['fields'] ?? [] as $field) {
            if ($field['type'] === 'richtext') {
                $keys[] = "fields.{$field['key']}";
            }
        }

        foreach ($definition['items']['fields'] ?? [] as $field) {
            if ($field['type'] === 'richtext') {
                $keys[] = "items.{$field['key']}";
            }
        }

        return $keys;
    }

    /**
     * Values of the given fields only: cast to their type, defaults applied, rich text sanitized
     * and empty strings stored as null. Keys that are not defined are dropped.
     *
     * @param  list<WidgetField>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function normalizeValues(array $fields, array $values, bool $sanitize = true): array
    {
        $normalized = [];

        foreach ($fields as $field) {
            $value = array_key_exists($field['key'], $values) ? $values[$field['key']] : $field['default'];
            $normalized[$field['key']] = $this->castValue($field, $value, $sanitize);
        }

        return $normalized;
    }

    /**
     * Normalized entries of a type. Every entry keeps (or receives) a stable `id`
     * that frontends can use as a key.
     *
     * @param  array<int, mixed>  $items
     * @return list<array<string, mixed>>
     */
    public function normalizeItems(string $type, array $items): array
    {
        $definition = $this->find($type)['items'] ?? null;

        if ($definition === null) {
            return [];
        }

        $normalized = [];

        foreach (array_values($items) as $item) {
            $item = (array) $item;
            $id = is_string($item['id'] ?? null) && preg_match('/^[\w-]{1,64}$/', $item['id']) ? $item['id'] : (string) Str::uuid();

            $normalized[] = ['id' => $id] + $this->normalizeValues($definition['fields'], $item);
        }

        return $normalized;
    }

    /**
     * @param  WidgetField  $field
     * @return array<int, mixed>
     */
    private function fieldRules(array $field): array
    {
        $presence = $field['required'] ? 'required' : 'nullable';

        return [$presence, ...match ($field['type']) {
            'text' => ['string', 'max:255'],
            'textarea' => ['string', 'max:5000'],
            'richtext' => ['string', 'max:1000000'],
            'image' => ['string', 'max:255', Rule::exists(MediaFile::class, 'path')->where('disk', config('cms.media_disk'))],
            'url' => ['string', 'max:2048', new MenuUrl],
            'number' => array_values(array_filter([
                'integer',
                $field['min'] !== null ? "min:{$field['min']}" : null,
                $field['max'] !== null ? "max:{$field['max']}" : null,
            ])),
            'boolean' => ['boolean'],
            'select' => [Rule::in(array_column($field['options'], 'value'))],
        }];
    }

    /**
     * @param  WidgetField  $field
     */
    private function castValue(array $field, mixed $value, bool $sanitize): mixed
    {
        if ($field['type'] === 'boolean') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $field['default'];
        }

        if ($field['type'] === 'number') {
            return is_numeric($value) ? (int) $value : $field['default'];
        }

        if ($field['type'] === 'select') {
            return is_scalar($value) && in_array((string) $value, array_column($field['options'], 'value'), true) ? (string) $value : $field['default'];
        }

        if (! is_scalar($value) || trim((string) $value) === '') {
            return null;
        }

        if ($field['type'] === 'richtext') {
            $html = $sanitize ? $this->sanitizer->sanitize((string) $value) : (string) $value;

            return ContentSanitizer::isBlank($html) ? null : $html;
        }

        return trim((string) $value);
    }

    /**
     * The full shape of a type, whatever was stored: missing keys get their defaults.
     *
     * @return WidgetTypeDefinition
     */
    private function normalizeDefinition(WidgetType $type): array
    {
        $items = $type->items;
        $required = array_values(array_intersect(array_keys(self::COMMON_FIELDS), (array) $type->required));

        return [
            'id' => $type->id,
            'key' => $type->key,
            'label' => $type->label,
            'description' => (string) $type->description,
            'icon' => $type->icon,
            'is_active' => $type->is_active,
            'required' => $required,
            'common_fields' => array_map(
                fn (string $key): array => $this->normalizeField([
                    'key' => $key,
                    'label' => self::COMMON_FIELDS[$key][0],
                    'type' => self::COMMON_FIELDS[$key][1],
                    'required' => in_array($key, $required, true),
                ]),
                array_keys(self::COMMON_FIELDS),
            ),
            'fields' => array_map($this->normalizeField(...), array_values((array) $type->fields)),
            'items' => is_array($items) ? [
                'label' => (string) ($items['label'] ?? 'Items'),
                'singular' => (string) ($items['singular'] ?? 'Item'),
                'min' => (int) ($items['min'] ?? 0),
                'max' => (int) ($items['max'] ?? 100),
                'fields' => array_map($this->normalizeField(...), array_values((array) ($items['fields'] ?? []))),
            ] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return WidgetField
     */
    private function normalizeField(array $field): array
    {
        $type = in_array($field['type'] ?? null, self::FIELD_TYPES, true) ? $field['type'] : 'text';
        $options = [];

        foreach ((array) ($field['options'] ?? []) as $option) {
            if (is_array($option) && isset($option['value'])) {
                $options[] = ['value' => (string) $option['value'], 'label' => (string) ($option['label'] ?? $option['value'])];
            }
        }

        return [
            'key' => (string) $field['key'],
            'label' => (string) ($field['label'] ?? Str::headline($field['key'])),
            'type' => $type,
            'required' => (bool) ($field['required'] ?? false),
            'default' => $field['default'] ?? ($type === 'boolean' ? false : null),
            'hint' => isset($field['hint']) && $field['hint'] !== '' ? (string) $field['hint'] : null,
            'options' => $options,
            'min' => isset($field['min']) ? (int) $field['min'] : null,
            'max' => isset($field['max']) ? (int) $field['max'] : null,
        ];
    }
}
