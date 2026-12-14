<?php

namespace Database\Factories;

use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductCategory>
 */
class ProductCategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true));

        return [
            'parent_id' => null,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->optional()->sentence(),
            'meta_title' => $name,
            'meta_keyword' => fake()->words(3, true),
            'meta_description' => fake()->sentence(12),
            'position' => 0,
            'status' => 1,
        ];
    }

    public function childOf(ProductCategory $parent): static
    {
        return $this->state(fn (array $attributes) => ['parent_id' => $parent->id]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 0]);
    }
}
