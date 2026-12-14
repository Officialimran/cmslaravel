<?php

namespace App\Models;

use App\Services\Widgets\WidgetTypeRegistry;
use Database\Factories\WidgetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

/**
 * A widget on a content item (e.g. a post): the common fields (title, subtitle, content, image)
 * plus the custom `fields` and repeatable `items` its `type` (a WidgetType key) defines.
 */
#[Fillable(['type', 'position', 'title', 'subtitle', 'content', 'image_path', 'fields', 'items'])]
class Widget extends Model
{
    /** @use HasFactory<WidgetFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'fields' => 'array',
            'items' => 'array',
        ];
    }

    /**
     * The content item the widget belongs to.
     *
     * @return MorphTo<Model, $this>
     */
    public function widgetable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => self::mediaUrl($this->image_path));
    }

    /**
     * Values of the type's current custom fields (fields added since get their default, removed ones
     * are dropped), each image accompanied by its public URL ("photo" => "photo_url"). Without paths,
     * images carry only their URL (API clients have no use for the Media Library path).
     *
     * @return array<string, mixed>
     */
    public function presentedFields(bool $withPaths = true): array
    {
        $registry = app(WidgetTypeRegistry::class);
        $fields = $registry->find($this->type)['fields'] ?? [];

        return self::withMediaUrls($registry->normalizeValues($fields, $this->fields ?? [], sanitize: false), $fields, $withPaths);
    }

    /**
     * Entries shaped by the type's current entry fields, each keeping its `id`, images with their URLs.
     *
     * @return list<array<string, mixed>>
     */
    public function presentedItems(bool $withPaths = true): array
    {
        $registry = app(WidgetTypeRegistry::class);
        $fields = $registry->find($this->type)['items']['fields'] ?? null;

        if ($fields === null) {
            return [];
        }

        return array_map(
            fn (array $item): array => ['id' => (string) ($item['id'] ?? '')] + self::withMediaUrls($registry->normalizeValues($fields, $item, sanitize: false), $fields, $withPaths),
            array_values(array_filter($this->items ?? [], is_array(...))),
        );
    }

    /**
     * Whether the widget's type has repeatable entries.
     */
    public function hasItems(): bool
    {
        return isset(app(WidgetTypeRegistry::class)->find($this->type)['items']);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private static function withMediaUrls(array $values, array $fields, bool $withPaths = true): array
    {
        foreach ($fields as $field) {
            if ($field['type'] === 'image' && array_key_exists($field['key'], $values)) {
                $values[$field['key'].'_url'] = self::mediaUrl($values[$field['key']]);

                if (! $withPaths) {
                    unset($values[$field['key']]);
                }
            }
        }

        return $values;
    }

    private static function mediaUrl(mixed $path): ?string
    {
        return is_string($path) && $path !== '' ? Storage::disk(config('cms.media_disk'))->url($path) : null;
    }
}
