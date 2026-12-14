<?php

namespace App\Services;

use App\Exceptions\ActionNotAllowedException;
use App\Models\WidgetType;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Support\Arr;

/**
 * Widget type authoring rules.
 *
 * - The key is chosen on creation and never changes (widgets and API consumers refer to the type by it).
 * - Field definitions are stored in their full, normalized shape, defaults cast to the field's kind.
 * - Inactive types are left out of the public API and cannot be added to posts or blogs; widgets that already
 *   use one keep working. A type that widgets use cannot be deleted: deactivate it instead.
 */
class WidgetTypeService
{
    public function __construct(private readonly WidgetTypeRegistry $registry) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): WidgetType
    {
        return WidgetType::query()->create([
            'key' => $data['key'],
            'position' => $data['position'] ?? ((int) WidgetType::query()->max('position') + 1),
            ...$this->attributes($data),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(WidgetType $type, array $data): WidgetType
    {
        $type->fill([
            ...$this->attributes($data),
            ...(array_key_exists('position', $data) && $data['position'] !== null ? ['position' => $data['position']] : []),
        ])->save();

        return $type;
    }

    /**
     * @throws ActionNotAllowedException when widgets still use the type.
     */
    public function delete(WidgetType $type): void
    {
        $count = $type->widgets()->count();

        if ($count > 0) {
            throw new ActionNotAllowedException("This type is used by {$count} widget(s). Remove them from their posts and blogs first, or deactivate the type instead.");
        }

        $type->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $items = $data['items'] ?? null;

        return [
            ...Arr::only($data, ['label', 'description', 'icon']),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'required' => array_values(array_intersect(array_keys(WidgetTypeRegistry::COMMON_FIELDS), $data['required'] ?? [])),
            'fields' => array_map($this->field(...), $data['fields'] ?? []),
            'items' => is_array($items) ? [
                'label' => $items['label'],
                'singular' => $items['singular'],
                'min' => (int) $items['min'],
                'max' => (int) $items['max'],
                'fields' => array_map($this->field(...), $items['fields']),
            ] : null,
        ];
    }

    /**
     * A field definition in its stored shape. Options and limits only apply to the kinds that use them.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function field(array $field): array
    {
        $type = $field['type'];
        $options = $type === 'select'
            ? array_map(fn (array $option): array => ['value' => (string) $option['value'], 'label' => (string) $option['label']], $field['options'] ?? [])
            : [];

        $definition = [
            'key' => $field['key'],
            'label' => $field['label'],
            'type' => $type,
            'required' => $type !== 'boolean' && (bool) ($field['required'] ?? false),
            'default' => null,
            'hint' => filled($field['hint'] ?? null) ? (string) $field['hint'] : null,
            'options' => $options,
            'min' => $type === 'number' && isset($field['min']) ? (int) $field['min'] : null,
            'max' => $type === 'number' && isset($field['max']) ? (int) $field['max'] : null,
        ];

        // The default is cast like a value of the field: "1" → 1 for numbers, unknown options → null, …
        $definition['default'] = $this->registry->normalizeValues([$definition], [$definition['key'] => $field['default'] ?? null])[$definition['key']];

        return $definition;
    }
}
