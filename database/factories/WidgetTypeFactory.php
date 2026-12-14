<?php

namespace Database\Factories;

use App\Models\WidgetType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A type with only the common fields: no custom fields and no entries.
 *
 * @extends Factory<WidgetType>
 */
class WidgetTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $label = Str::headline(fake()->unique()->words(2, true));

        return [
            'key' => Str::snake(Str::lower($label)),
            'label' => $label,
            'description' => fake()->sentence(),
            'icon' => 'squares',
            'required' => [],
            'fields' => [],
            'items' => null,
            'is_active' => true,
            'position' => 0,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /**
     * Custom fields with the given definitions ({key, label, type, ...}).
     *
     * @param  list<array<string, mixed>>  $fields
     */
    public function withFields(array $fields): static
    {
        return $this->state(fn (array $attributes) => ['fields' => $fields]);
    }

    /**
     * Repeatable entries with the given field definitions.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    public function withItems(array $fields, int $min = 0, int $max = 50): static
    {
        return $this->state(fn (array $attributes) => [
            'items' => ['label' => 'Entries', 'singular' => 'Entry', 'min' => $min, 'max' => $max, 'fields' => $fields],
        ]);
    }

    /**
     * A testimonial: name, designation, rating and client image.
     */
    public function testimonial(): static
    {
        return $this->state(fn (array $attributes) => ['key' => 'testimonial', 'label' => 'Testimonial'])->withFields([
            ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
            ['key' => 'designation', 'label' => 'Designation', 'type' => 'text'],
            ['key' => 'rating', 'label' => 'Rating', 'type' => 'number', 'min' => 1, 'max' => 5, 'default' => 5],
            ['key' => 'client_image', 'label' => 'Client image', 'type' => 'image'],
        ]);
    }

    /**
     * An FAQ: repeatable question / answer entries.
     */
    public function faq(): static
    {
        return $this->state(fn (array $attributes) => ['key' => 'faq', 'label' => 'FAQ'])->withItems([
            ['key' => 'question', 'label' => 'Question', 'type' => 'text', 'required' => true],
            ['key' => 'answer', 'label' => 'Answer', 'type' => 'richtext', 'required' => true],
        ], min: 1);
    }
}
