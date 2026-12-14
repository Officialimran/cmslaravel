<?php

namespace App\Http\Requests\Admin;

use App\Enums\MenuItemType;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use App\Rules\MenuUrl;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create or update a menu.
 *
 * `locations` and `items` are optional: when present they replace the menu's
 * location assignments / its whole item tree. Items are sent as a flat list in
 * display order; `parent_key` points at the `key` of an item earlier in the
 * list, which allows unlimited nesting while making cycles impossible.
 */
class SaveMenuRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Menu|null $menu */
        $menu = $this->route('menu');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique(Menu::class)->ignore($menu)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],

            'locations' => ['sometimes', 'array'],
            'locations.*' => ['string', 'distinct', Rule::in(array_keys(config('navigation.locations')))],

            'items' => ['sometimes', 'array', 'max:'.config('navigation.max_items_per_menu')],
            'items.*.id' => [
                'nullable', 'integer', 'distinct',
                Rule::exists(MenuItem::class, 'id')->where('menu_id', $menu?->getKey() ?? 0),
            ],
            'items.*.key' => ['required', 'string', 'max:64', 'distinct'],
            'items.*.parent_key' => ['nullable', 'string', 'max:64'],
            'items.*.type' => ['required', Rule::enum(MenuItemType::class)],
            'items.*.reference_id' => ['nullable', 'integer'],
            'items.*.label' => ['required', 'string', 'max:255'],
            'items.*.url' => ['nullable', 'string', 'max:2048', new MenuUrl],
            'items.*.target' => ['sometimes', Rule::in(MenuItem::TARGETS)],
            'items.*.rel' => ['nullable', 'string', 'max:100', 'regex:/^[a-z ]+$/'],
            'items.*.icon' => ['nullable', 'string', Rule::in(array_keys(config('navigation.icons')))],
            'items.*.image_path' => ['nullable', 'string', 'max:255', 'regex:/^menus\/[A-Za-z0-9_\-\/]+\.(jpe?g|png|webp|gif)$/'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.badge' => ['nullable', 'string', 'max:30'],
            'items.*.css_class' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9 _:\-\/\[\].%]+$/'],
            'items.*.style' => ['sometimes', Rule::in(MenuItem::STYLES)],
            'items.*.visibility' => ['sometimes', Rule::in(MenuItem::VISIBILITIES)],
            'items.*.is_mega' => ['sometimes', 'boolean'],
            'items.*.mega_columns' => ['sometimes', 'integer', 'between:'.MenuItem::MIN_MEGA_COLUMNS.','.MenuItem::MAX_MEGA_COLUMNS],
            'items.*.is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Cross-item checks that single-field rules cannot express.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $items = $this->input('items');

                if (! is_array($items) || $validator->errors()->has('items.*')) {
                    return;
                }

                $this->validateHierarchy($validator, $items);
                $this->validateLinks($validator, $items);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'items.*.label' => 'navigation label',
            'items.*.url' => 'URL',
            'items.*.rel' => 'rel attribute',
            'items.*.css_class' => 'CSS classes',
            'items.*.mega_columns' => 'mega menu columns',
        ];
    }

    /**
     * Derive a slug from the name when none was supplied.
     */
    protected function prepareForValidation(): void
    {
        if (blank($this->input('slug')) && filled($this->input('name'))) {
            $this->merge(['slug' => Str::slug($this->string('name'))]);
        }
    }

    /**
     * A parent must appear earlier in the list than its children.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function validateHierarchy(Validator $validator, array $items): void
    {
        $seenKeys = [];

        foreach ($items as $index => $item) {
            $parentKey = $item['parent_key'] ?? null;

            if ($parentKey !== null && ! isset($seenKeys[$parentKey])) {
                $validator->errors()->add("items.{$index}.parent_key", 'The parent of this menu item is missing or listed after it.');
            }

            $seenKeys[$item['key']] = true;
        }
    }

    /**
     * Custom links need a URL; post and category items need existing content.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function validateLinks(Validator $validator, array $items): void
    {
        $existing = [
            MenuItemType::Post->value => $this->existingIds(Post::class, MenuItemType::Post, $items),
            MenuItemType::Category->value => $this->existingIds(Category::class, MenuItemType::Category, $items),
        ];

        foreach ($items as $index => $item) {
            $type = MenuItemType::from($item['type']);

            if ($type === MenuItemType::Custom && blank($item['url'] ?? null)) {
                $validator->errors()->add("items.{$index}.url", 'A custom link needs a URL.');
            }

            if ($type->referencesContent() && ! in_array((int) ($item['reference_id'] ?? 0), $existing[$type->value], true)) {
                $validator->errors()->add("items.{$index}.reference_id", "The selected {$type->value} no longer exists.");
            }
        }
    }

    /**
     * @param  class-string<Post|Category>  $model
     * @param  array<int, array<string, mixed>>  $items
     * @return list<int>
     */
    private function existingIds(string $model, MenuItemType $type, array $items): array
    {
        $ids = collect($items)
            ->where('type', $type->value)
            ->pluck('reference_id')
            ->filter()
            ->unique();

        return $ids->isEmpty() ? [] : $model::query()->whereKey($ids)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }
}
