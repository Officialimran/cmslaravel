<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductVariation>
 */
class ProductVariationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $color = fake()->randomElement([['Red', '#dc2626'], ['Blue', '#2563eb'], ['Black', '#111827'], ['Green', '#16a34a']]);

        return [
            'product_id' => Product::factory()->variable(),
            'color_name' => $color[0],
            'color_code' => $color[1],
            'size' => fake()->randomElement(config('ecommerce.sizes')),
            'sku' => 'VAR-'.Str::upper(Str::random(8)),
            'quantity' => fake()->numberBetween(0, 40),
            'price' => fake()->numberBetween(4, 40) * 50,
        ];
    }
}
