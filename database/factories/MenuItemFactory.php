<?php

namespace Database\Factories;

use App\Enums\MenuItemType;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Post;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MenuItem>
 */
class MenuItemFactory extends Factory
{
    /**
     * Define the model's default state: an active, top-level custom link.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $label = Str::title(fake()->unique()->words(2, true));

        return [
            'menu_id' => Menu::factory(),
            'parent_id' => null,
            'type' => MenuItemType::Custom,
            'reference_id' => null,
            'label' => $label,
            'url' => '/'.Str::slug($label),
            'position' => 0,
        ];
    }

    /**
     * Nest the item under another item of the same menu.
     */
    public function childOf(MenuItem $parent): static
    {
        return $this->state(['menu_id' => $parent->menu_id, 'parent_id' => $parent->id]);
    }

    public function heading(): static
    {
        return $this->state(['type' => MenuItemType::Heading, 'url' => null]);
    }

    public function forPost(Post $post): static
    {
        return $this->state(['type' => MenuItemType::Post, 'reference_id' => $post->id, 'url' => null, 'label' => $post->title]);
    }

    public function forCategory(Category $category): static
    {
        return $this->state(['type' => MenuItemType::Category, 'reference_id' => $category->id, 'url' => null, 'label' => $category->name]);
    }

    public function mega(int $columns = 4): static
    {
        return $this->state(['is_mega' => true, 'mega_columns' => $columns]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
