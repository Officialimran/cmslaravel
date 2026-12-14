<?php

namespace App\Models;

use App\Services\Widgets\WidgetTypeRegistry;
use Database\Factories\WidgetTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A widget type defined in the admin panel, exposed through the API and used to add widgets to
 * posts. Every type has the common fields (title, subtitle, content, image); its `key` identifies
 * it (widgets reference their type by it) and never changes.
 *
 * - required: which common fields must be filled
 * - fields:   custom field definitions
 * - items:    {label, singular, min, max, fields} for repeatable entries, or null
 */
#[Fillable(['key', 'label', 'description', 'icon', 'required', 'fields', 'items', 'is_active', 'position'])]
class WidgetType extends Model
{
    /** @use HasFactory<WidgetTypeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required' => 'array',
            'fields' => 'array',
            'items' => 'array',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * The registry caches the type definitions; any change to a type invalidates it.
     */
    protected static function booted(): void
    {
        static::saved(fn () => app(WidgetTypeRegistry::class)->flush());
        static::deleted(fn () => app(WidgetTypeRegistry::class)->flush());
    }

    /**
     * Widgets of this type.
     *
     * @return HasMany<Widget, $this>
     */
    public function widgets(): HasMany
    {
        return $this->hasMany(Widget::class, 'type', 'key');
    }
}
