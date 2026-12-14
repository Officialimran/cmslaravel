<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\Widget;
use App\Models\WidgetType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A widget on a new post, of a new type without custom fields, unless told otherwise
 * (`for($post, 'widgetable')`, `ofType($type)`).
 *
 * @extends Factory<Widget>
 */
class WidgetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'widgetable_type' => (new Post)->getMorphClass(),
            'widgetable_id' => Post::factory(),
            'type' => fn (): string => WidgetType::factory()->create()->key,
            'position' => 0,
            'title' => rtrim(fake()->sentence(4), '.'),
            'subtitle' => fake()->sentence(6),
            'content' => '<p>'.fake()->paragraph().'</p>',
            'image_path' => null,
            'fields' => [],
            'items' => [],
        ];
    }

    /**
     * A widget of the given type, with the given custom field values.
     *
     * @param  array<string, mixed>  $fields
     */
    public function ofType(WidgetType $type, array $fields = []): static
    {
        return $this->state(fn (array $attributes) => ['type' => $type->key, 'fields' => $fields]);
    }

    /**
     * Question / answer entries, as the WidgetTypeFactory::faq() type defines them.
     */
    public function withQuestions(int $questions = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'items' => collect(range(1, $questions))->map(fn (int $index): array => [
                'id' => (string) Str::uuid(),
                'question' => rtrim(fake()->sentence(6), '.').'?',
                'answer' => '<p>'.fake()->paragraph().'</p>',
            ])->all(),
        ]);
    }
}
