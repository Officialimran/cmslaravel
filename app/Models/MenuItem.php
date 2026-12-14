<?php

namespace App\Models;

use App\Enums\MenuItemType;
use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'parent_id', 'type', 'reference_id', 'label', 'url', 'target', 'rel', 'icon', 'image_path', 'description',
    'badge', 'css_class', 'style', 'visibility', 'is_mega', 'mega_columns', 'is_active', 'position',
])]
class MenuItem extends Model
{
    /** @use HasFactory<MenuItemFactory> */
    use HasFactory;

    /** @var list<string> */
    public const TARGETS = ['_self', '_blank'];

    /** @var list<string> */
    public const STYLES = ['link', 'button'];

    /** @var list<string> */
    public const VISIBILITIES = ['all', 'desktop', 'mobile'];

    public const MIN_MEGA_COLUMNS = 2;

    public const MAX_MEGA_COLUMNS = 6;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => MenuItemType::class,
            'reference_id' => 'integer',
            'is_mega' => 'boolean',
            'mega_columns' => 'integer',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * Public URL of the item's image (mega menu tile / promo image).
     *
     * @return Attribute<string|null, never>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->image_path
            ? Storage::disk(config('cms.media_disk'))->url($this->image_path)
            : null);
    }

    /**
     * @return BelongsTo<Menu, $this>
     */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    /**
     * @return BelongsTo<MenuItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'parent_id');
    }

    /**
     * @return HasMany<MenuItem, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(MenuItem::class, 'parent_id')->orderBy('position')->orderBy('id');
    }

    /**
     * The linked post. Only meaningful when the item's type is "post".
     *
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'reference_id');
    }

    /**
     * The linked category. Only meaningful when the item's type is "category".
     *
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'reference_id');
    }
}
