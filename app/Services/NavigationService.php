<?php

namespace App\Services;

use App\Enums\MenuItemType;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Read side of the navigation system: resolves a menu into the nested,
 * render-ready tree used by the Blade components and the public API.
 *
 * Only what a visitor may see is included — inactive menus and items are left
 * out, as are items linking to unpublished posts or hidden categories, each
 * together with its submenu.
 *
 * Trees are cached. Rather than tracking individual keys, every key embeds a
 * version token that `flush()` replaces, which orphans all previous entries.
 *
 * @phpstan-type Node array{id: int, type: string, label: string, url: string|null, target: string, rel: string|null, icon: string|null, icon_path: string|null, image_url: string|null, description: string|null, badge: string|null, css_class: string|null, style: string, visibility: string, is_mega: bool, mega_columns: int, children: list<array<string, mixed>>}
 * @phpstan-type Tree array{id: int, name: string, slug: string, items: list<Node>}
 */
class NavigationService
{
    private const VERSION_KEY = 'navigation:version';

    /**
     * The menu displayed in a location, or null when none is assigned (or it is inactive).
     *
     * @return Tree|null
     */
    public function forLocation(string $location): ?array
    {
        return $this->remember("location:{$location}", fn (): ?Menu => Menu::query()
            ->where('is_active', true)
            ->whereRelation('locations', 'location', $location)
            ->first());
    }

    /**
     * A menu by its slug, for templates that place a specific menu regardless of location.
     *
     * @return Tree|null
     */
    public function forSlug(string $slug): ?array
    {
        return $this->remember("slug:{$slug}", fn (): ?Menu => Menu::query()
            ->where('is_active', true)
            ->where('slug', $slug)
            ->first());
    }

    /**
     * Every configured location with its menu (null when unassigned).
     *
     * @return array<string, Tree|null>
     */
    public function all(): array
    {
        $locations = array_keys(config('navigation.locations'));

        return array_combine($locations, array_map($this->forLocation(...), $locations));
    }

    /**
     * Invalidate every cached menu tree.
     */
    public function flush(): void
    {
        Cache::forever(self::VERSION_KEY, Str::random(12));
    }

    /**
     * @param  callable(): (Menu|null)  $findMenu
     * @return Tree|null
     */
    private function remember(string $key, callable $findMenu): ?array
    {
        $version = Cache::rememberForever(self::VERSION_KEY, fn (): string => Str::random(12));

        // Wrapped in an array so "no menu" is cached too instead of being re-queried on every request.
        $cached = Cache::remember("navigation:{$version}:{$key}", config('navigation.cache_ttl'), function () use ($findMenu): array {
            $menu = $findMenu();

            return ['tree' => $menu ? $this->build($menu) : null];
        });

        return $cached['tree'];
    }

    /**
     * @return Tree
     */
    private function build(Menu $menu): array
    {
        $items = $menu->items()->where('is_active', true)->get();

        $slugs = [
            MenuItemType::Post->value => $this->visibleSlugs(Post::query()->published(), MenuItemType::Post, $items),
            MenuItemType::Category->value => $this->visibleSlugs(Category::query()->where('is_active', true), MenuItemType::Category, $items),
        ];

        return [
            'id' => $menu->id,
            'name' => $menu->name,
            'slug' => $menu->slug,
            'items' => $this->nodes($items->groupBy(fn (MenuItem $item): int => $item->parent_id ?? 0), 0, $slugs),
        ];
    }

    /**
     * Slugs, keyed by id, of the linked content that visitors are allowed to see.
     *
     * @param  Builder<Post>|Builder<Category>  $visible
     * @param  Collection<int, MenuItem>  $items
     * @return array<int, string>
     */
    private function visibleSlugs($visible, MenuItemType $type, Collection $items): array
    {
        $ids = $items->where('type', $type)->pluck('reference_id')->filter()->unique();

        return $ids->isEmpty() ? [] : $visible->whereKey($ids)->pluck('slug', 'id')->all();
    }

    /**
     * @param  Collection<int, Collection<int, MenuItem>>  $itemsByParent
     * @param  array<string, array<int, string>>  $slugs
     * @return list<Node>
     */
    private function nodes(Collection $itemsByParent, int $parentId, array $slugs): array
    {
        $nodes = [];

        foreach ($itemsByParent->get($parentId, []) as $item) {
            $url = $this->url($item, $slugs);

            if ($url === null && $item->type !== MenuItemType::Heading) {
                continue;
            }

            $nodes[] = [
                'id' => $item->id,
                'type' => $item->type->value,
                'label' => $item->label,
                'url' => $url,
                'target' => $item->target,
                'rel' => $this->rel($item),
                'icon' => $item->icon,
                'icon_path' => $item->icon ? config("navigation.icons.{$item->icon}") : null,
                'image_url' => $item->image_url,
                'description' => $item->description,
                'badge' => $item->badge,
                'css_class' => $item->css_class,
                'style' => $item->style,
                'visibility' => $item->visibility,
                'is_mega' => $item->is_mega,
                'mega_columns' => $item->mega_columns,
                'children' => $this->nodes($itemsByParent, $item->id, $slugs),
            ];
        }

        return $nodes;
    }

    /**
     * The item's link, or null when it has none (headings) or its content is not publicly visible.
     *
     * @param  array<string, array<int, string>>  $slugs
     */
    private function url(MenuItem $item, array $slugs): ?string
    {
        if ($item->type === MenuItemType::Custom) {
            return $item->url;
        }

        if (! $item->type->referencesContent()) {
            return null;
        }

        $slug = $slugs[$item->type->value][$item->reference_id] ?? null;

        return $slug === null
            ? null
            : str_replace('{slug}', rawurlencode($slug), config("navigation.link_patterns.{$item->type->value}"));
    }

    /**
     * Links opening a new tab always carry "noopener noreferrer" on top of any custom rel values.
     */
    private function rel(MenuItem $item): ?string
    {
        $values = preg_split('/\s+/', (string) $item->rel, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($item->target === '_blank') {
            $values = [...$values, 'noopener', 'noreferrer'];
        }

        return $values === [] ? null : implode(' ', array_unique($values));
    }
}
