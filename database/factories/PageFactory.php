<?php

namespace Database\Factories;

use App\Enums\PageStatus;
use App\Models\Admin;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = rtrim(fake()->unique()->sentence(3), '.');

        return [
            'admin_id' => Admin::factory(),
            'title' => $title,
            'slug' => Str::slug($title),
            'excerpt' => fake()->sentence(12),
            'status' => PageStatus::Inactive,
            'published_at' => null,
        ];
    }

    /**
     * Active and already visible on the website.
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PageStatus::Active,
            'published_at' => now()->subDay(),
        ]);
    }
}
