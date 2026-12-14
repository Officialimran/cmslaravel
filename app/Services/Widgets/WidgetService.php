<?php

namespace App\Services\Widgets;

use App\Models\Widget;
use App\Services\ContentSanitizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Saves the widgets of a content item (a model using HasWidgets) from its form or API input.
 *
 * - The list replaces the item's widgets, in the given order. A widget sent with the id of one of
 *   the item's widgets updates it (its type never changes); others are created; missing ones are deleted.
 * - Values are reduced to the type's schema: common fields trimmed, rich text sanitized, custom
 *   fields and entries cast and defaulted.
 */
class WidgetService
{
    public function __construct(
        private readonly WidgetTypeRegistry $types,
        private readonly ContentSanitizer $sanitizer,
    ) {}

    /**
     * @param  Model  $owner  A model using App\Models\Concerns\HasWidgets.
     * @param  list<array<string, mixed>>  $widgets
     */
    public function sync(Model $owner, array $widgets): void
    {
        /** @var MorphMany<Widget, Model> $relation */
        $relation = $owner->widgets();
        $existing = $relation->get()->keyBy('id');
        $kept = [];

        foreach (array_values($widgets) as $position => $data) {
            $widget = $existing->get((int) ($data['id'] ?? 0)) ?? $relation->make(['type' => $data['type']]);
            $widget->fill([...$this->attributes($widget->type, $data), 'position' => $position])->save();
            $kept[] = $widget->id;
        }

        Widget::query()->whereMorphedTo('widgetable', $owner)->whereNotIn('id', $kept)->delete();
        $owner->unsetRelation('widgets');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(string $type, array $data): array
    {
        $definition = $this->types->find($type);
        $text = fn (string $key): ?string => is_string($data[$key] ?? null) && trim($data[$key]) !== '' ? trim($data[$key]) : null;

        $content = $text('content');

        if ($content !== null) {
            $content = $this->sanitizer->sanitize($content);
            $content = ContentSanitizer::isBlank($content) ? null : $content;
        }

        return [
            'title' => $text('title'),
            'subtitle' => $text('subtitle'),
            'content' => $content,
            'image_path' => $text('image'),
            'fields' => $this->types->normalizeValues($definition['fields'] ?? [], (array) ($data['fields'] ?? [])),
            'items' => $this->types->normalizeItems($type, (array) ($data['items'] ?? [])),
        ];
    }
}
