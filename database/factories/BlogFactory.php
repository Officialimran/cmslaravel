<?php

namespace Database\Factories;

use App\Enums\BlogStatus;
use App\Models\Admin;
use App\Models\Blog;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Blog>
 */
class BlogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = rtrim(fake()->unique()->sentence(5), '.');

        return [
            'admin_id' => Admin::factory(),
            'title' => $title,
            'subheading' => fake()->sentence(8),
            'slug' => Str::slug($title),
            'excerpt' => fake()->paragraph(),
            'content' => '<p>'.implode('</p><p>', fake()->paragraphs(5)).'</p>',
            'published_at' => null,
            'is_featured' => false,
            'is_trending' => false,
            'is_home' => false,
            'status' => BlogStatus::Inactive,
        ];
    }

    /**
     * Active and already visible on the website.
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BlogStatus::Active,
            'published_at' => now()->subDay(),
        ]);
    }

    public function featured(): static
    {
        return $this->state(fn (array $attributes) => ['is_featured' => true]);
    }

    public function trending(): static
    {
        return $this->state(fn (array $attributes) => ['is_trending' => true]);
    }

    public function onHome(): static
    {
        return $this->state(fn (array $attributes) => ['is_home' => true]);
    }
}
