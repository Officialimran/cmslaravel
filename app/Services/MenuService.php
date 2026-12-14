<?php

namespace App\Services;

use App\Enums\MenuItemType;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\MenuLocation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menu authoring rules.
 *
 * - A menu's item tree is saved as a whole: listed items are created or
 *   updated in place (ids are stable), items left out are deleted.
 * - A location shows one menu; assigning a menu to a location replaces the previous one.
 * - Item images no longer referenced by any item are deleted after the database commit.
 * - Every change invalidates the cached public navigation.
 */
class MenuService
{
    /**
     * Item attributes copied verbatim from validated input.
     *
     * @var list<string>
     */
    private const ITEM_ATTRIBUTES = [
        'label', 'target', 'rel', 'icon', 'image_path', 'description', 'badge', 'css_class',
        'style', 'visibility', 'is_mega', 'mega_columns', 'is_active',
    ];

    public function __construct(private readonly NavigationService $navigation) {}

    /**
     * The configured website locations, each with the menu currently assigned to it.
     *
     * @return list<array{key: string, label: string, description: string, menu_id: int|null, menu_name: string|null}>
     */
    public function locations(): array
    {
        $assigned = MenuLocation::query()->with('menu:id,name')->get()->keyBy('location');

        return collect(config('navigation.locations'))
            ->map(fn (array $location, string $key): array => [
                'key' => $key,
                'label' => $location['label'],
                'description' => $location['description'],
                'menu_id' => $assigned->get($key)?->menu_id,
                'menu_name' => $assigned->get($key)?->menu?->name,
            ])
            ->values()
            ->all();
    }

    /**
     * Load everything the menu editor shows: locations, items and the content each item links to.
     */
    public function loadForEditing(Menu $menu): Menu
    {
        return $menu->load([
            'locations',
            'items.post:id,title,status,published_at',
            'items.category:id,name,is_active',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Menu
    {
        return $this->save(new Menu, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Menu $menu, array $data): Menu
    {
        return $this->save($menu, $data);
    }

    public function delete(Menu $menu): void
    {
        $images = $menu->items()->whereNotNull('image_path')->pluck('image_path')->all();

        $menu->delete();

        $this->deleteUnusedImages($images);
        $this->navigation->flush();
    }

    /**
     * Set which menu each location displays; a null menu id clears the location.
     * Locations missing from the map are left untouched.
     *
     * @param  array<string, int|string|null>  $assignments
     */
    public function assignLocations(array $assignments): void
    {
        DB::transaction(function () use ($assignments): void {
            foreach ($assignments as $location => $menuId) {
                if ($menuId === null) {
                    MenuLocation::query()->where('location', $location)->delete();
                } else {
                    MenuLocation::query()->updateOrCreate(['location' => $location], ['menu_id' => (int) $menuId]);
                }
            }
        });

        $this->navigation->flush();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(Menu $menu, array $data): Menu
    {
        $obsoleteImages = DB::transaction(function () use ($menu, $data): array {
            $menu->fill(Arr::only($data, ['name', 'slug', 'description', 'is_active']));
            $menu->save();

            if (array_key_exists('locations', $data)) {
                $this->syncLocations($menu, $data['locations']);
            }

            return array_key_exists('items', $data) ? $this->syncItems($menu, $data['items']) : [];
        });

        $this->deleteUnusedImages($obsoleteImages);
        $this->navigation->flush();

        return $menu;
    }

    /**
     * Make the given locations (and only those) display this menu.
     *
     * @param  list<string>  $locations
     */
    private function syncLocations(Menu $menu, array $locations): void
    {
        $menu->locations()->whereNotIn('location', $locations)->delete();

        foreach ($locations as $location) {
            MenuLocation::query()->updateOrCreate(['location' => $location], ['menu_id' => $menu->getKey()]);
        }
    }

    /**
     * Replace the menu's item tree with the given flat, ordered list.
     *
     * Parents always precede their children (enforced by validation), so each
     * item's parent already has a database id by the time the item is saved.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<string> Image paths that may no longer be referenced.
     */
    private function syncItems(Menu $menu, array $items): array
    {
        $existing = $menu->items()->get()->keyBy('id');
        $previousImages = $existing->pluck('image_path')->filter()->all();

        $idsByKey = [];
        $nextPosition = [];
        $keptIds = [];

        foreach ($items as $data) {
            $parentId = isset($data['parent_key']) ? $idsByKey[$data['parent_key']] : null;
            $siblingGroup = $parentId ?? 0;
            $type = MenuItemType::from($data['type']);

            /** @var MenuItem $item */
            $item = $existing->get($data['id'] ?? null) ?? new MenuItem;
            $item->fill(Arr::only($data, self::ITEM_ATTRIBUTES));
            $item->fill([
                'parent_id' => $parentId,
                'type' => $type,
                'reference_id' => $type->referencesContent() ? ($data['reference_id'] ?? null) : null,
                'url' => $type === MenuItemType::Custom ? ($data['url'] ?? null) : null,
                'position' => $nextPosition[$siblingGroup] = ($nextPosition[$siblingGroup] ?? -1) + 1,
            ]);

            if ($parentId !== null) {
                $item->is_mega = false;
            }

            $item->menu()->associate($menu);
            $item->save();

            $idsByKey[$data['key']] = $keptIds[] = $item->getKey();
        }

        // Removed after the kept items were re-parented, so the cascade only takes real leftovers.
        $menu->items()->whereKeyNot($keptIds)->delete();

        return $previousImages;
    }

    /**
     * Delete the given image files unless a menu item still uses them.
     *
     * @param  list<string>  $paths
     */
    private function deleteUnusedImages(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        $stillUsed = MenuItem::query()->whereIn('image_path', $paths)->pluck('image_path')->all();

        Storage::disk(config('cms.media_disk'))->delete(array_values(array_diff($paths, $stillUsed)));
    }
}
