<?php

namespace App\Http\Requests\Concerns;

use App\Services\ContentSanitizer;
use App\Services\Widgets\WidgetTypeRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Validation of the `widgets` of content that holds widgets (a model using HasWidgets).
 *
 * `widgets` (optional) is the ordered list of widgets: an array, or a JSON-encoded array in multipart
 * requests. Each has a `type` (an active widget type key) and an `id` when it is one of the item's
 * existing widgets (whose type then cannot change), the common fields `title`, `subtitle`, `content`
 * and `image` (Media Library path), and the type's custom `fields` and entries (`items`).
 *
 * Use: add `...$this->widgetRules()` to rules(), `$this->widgetMessages()` to messages(),
 * `$this->widgetAttributes()` to attributes(), and call `$this->prepareWidgets()` in prepareForValidation().
 */
trait ValidatesWidgets
{
    /**
     * The content item being updated, or null when one is created.
     */
    abstract protected function widgetOwner(): ?Model;

    /**
     * Readable names for the widget fields in validation messages.
     *
     * @return array<string, string>
     */
    protected function widgetAttributes(): array
    {
        $types = app(WidgetTypeRegistry::class);
        $attributes = [];

        foreach ($this->widgetInput() as $index => $widget) {
            $type = $types->find($widget['type'] ?? null);

            if ($type !== null) {
                $attributes = [...$attributes, ...$types->attributes($type['key'], "widgets.{$index}.", "{$type['label']} widget ".($index + 1), $widget)];
            }
        }

        return $attributes;
    }

    /**
     * @return array<string, string>
     */
    protected function widgetMessages(): array
    {
        return [
            'widgets.*.type.in' => 'Choose an active widget type.',
            'widgets.*.image.exists' => 'The selected image is no longer in the Media Library.',
            'widgets.*.fields.*.exists' => 'The selected image is no longer in the Media Library.',
        ];
    }

    /**
     * Rules for the widget list, and for each widget those of its type's schema.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function widgetRules(): array
    {
        $types = app(WidgetTypeRegistry::class);
        $existingTypes = $this->widgetOwner()?->widgets()->pluck('type')->all() ?? [];

        $rules = [
            'widgets' => ['sometimes', 'nullable', 'array', 'max:50'],
            'widgets.*' => ['array'],
            'widgets.*.id' => ['nullable', 'integer'],
            'widgets.*.type' => ['required', 'string', Rule::in(array_unique([...$types->activeKeys(), ...$existingTypes]))],
        ];

        foreach ($this->widgetInput() as $index => $widget) {
            if (is_string($widget['type'] ?? null)) {
                $rules = [...$rules, ...$types->rules($widget['type'], "widgets.{$index}.")];
            }
        }

        return $rules;
    }

    /**
     * Decode a JSON-encoded list, keep the type of the owner's existing widgets, and blank empty rich text.
     */
    protected function prepareWidgets(): void
    {
        $widgets = $this->input('widgets');

        if (is_string($widgets)) {
            $decoded = json_decode($widgets, true);
            $widgets = $widgets === '' ? [] : (is_array($decoded) ? $decoded : $widgets);
        }

        if (! is_array($widgets)) {
            if ($widgets !== null) {
                $this->merge(['widgets' => $widgets]);
            }

            return;
        }

        $types = app(WidgetTypeRegistry::class);
        $existing = $this->widgetOwner()?->widgets()->pluck('type', 'id')->all() ?? [];

        foreach ($widgets as $index => $widget) {
            if (! is_array($widget)) {
                continue;
            }

            if (isset($widget['id']) && is_numeric($widget['id']) && isset($existing[(int) $widget['id']])) {
                $widget['type'] = $existing[(int) $widget['id']];
            }

            foreach (is_string($widget['type'] ?? null) ? $types->richTextKeys($widget['type']) : [] as $key) {
                if (str_starts_with($key, 'items.')) {
                    $field = substr($key, 6);

                    foreach ((array) ($widget['items'] ?? []) as $itemIndex => $item) {
                        if (is_array($item) && is_string($item[$field] ?? null) && ContentSanitizer::isBlank($item[$field])) {
                            $widget['items'][$itemIndex][$field] = null;
                        }
                    }
                } elseif (is_string(Arr::get($widget, $key)) && ContentSanitizer::isBlank(Arr::get($widget, $key))) {
                    Arr::set($widget, $key, null);
                }
            }

            $widgets[$index] = $widget;
        }

        $this->merge(['widgets' => $widgets]);
    }

    /**
     * The widgets sent, as arrays keyed by their index.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function widgetInput(): array
    {
        $widgets = $this->input('widgets');

        return is_array($widgets) ? array_filter($widgets, is_array(...)) : [];
    }
}
