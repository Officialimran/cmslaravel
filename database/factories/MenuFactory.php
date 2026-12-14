<?php

namespace Database\Factories;

use App\Models\Menu;
use App\Models\MenuLocation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Menu>
 */
class MenuFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true)).' Menu';

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * Display the menu in the given website location (see config/navigation.php).
     */
    public function assignedTo(string $location): static
    {
        return $this->afterCreating(function (Menu $menu) use ($location): void {
            MenuLocation::query()->updateOrCreate(['location' => $location], ['menu_id' => $menu->id]);
        });
    }
}
