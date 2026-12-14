<?php

namespace Database\Factories;

use App\Enums\BackorderPolicy;
use App\Enums\DiscountType;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\ProductVariation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state: an active simple product in stock.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(3, true));
        $price = fake()->numberBetween(3, 300) * 50;

        return [
            'type' => ProductType::Simple,
            'name' => $name,
            'slug' => Str::slug($name),
            'sku' => strtoupper(Str::random(3)).'-'.fake()->unique()->numerify('#####'),
            'barcode' => fake()->optional()->ean13(),
            'short_description' => '<p>'.fake()->sentence(14).'</p>',
            'description' => '<p>'.implode('</p><p>', fake()->paragraphs(3)).'</p>',
            'is_featured' => false,
            'regular_price' => $price,
            'cost_price' => round($price * fake()->randomFloat(2, 0.45, 0.7), 2),
            'manage_stock' => true,
            'stock_quantity' => fake()->numberBetween(0, 120),
            'low_stock_threshold' => 5,
            'backorders' => BackorderPolicy::No,
            'stock_status' => StockStatus::InStock,
            'weight' => fake()->randomFloat(3, 0.1, 3),
            'length' => fake()->numberBetween(10, 60),
            'width' => fake()->numberBetween(10, 40),
            'height' => fake()->numberBetween(2, 20),
            'tax_class' => 'standard',
            'meta_title' => $name,
            'meta_keyword' => fake()->words(4, true),
            'meta_description' => fake()->sentence(16),
            'status' => ProductStatus::Active,
        ];
    }

    /**
     * A variable product; give it variations with withVariations().
     */
    public function variable(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => ProductType::Variable,
            'regular_price' => null,
            'stock_quantity' => 0,
        ]);
    }

    /**
     * @param  list<string>  $colors  "Name:#hex" pairs.
     * @param  list<string>  $sizes
     */
    public function withVariations(array $colors = ['Black:#111827', 'White:#f9fafb'], array $sizes = ['S', 'M', 'L'], int $basePrice = 800): static
    {
        return $this->variable()->afterCreating(function (Product $product) use ($colors, $sizes, $basePrice): void {
            $sizeStep = 50;

            foreach ($colors as $color) {
                [$colorName, $colorCode] = explode(':', $color);

                foreach ($sizes as $index => $size) {
                    ProductVariation::factory()->for($product)->create([
                        'color_name' => $colorName,
                        'color_code' => $colorCode,
                        'size' => $size,
                        'sku' => Str::upper(Str::substr(Str::slug($product->slug, ''), 0, 6)).'-'.$product->id.'-'.Str::upper(Str::slug($colorName, '')).'-'.$size,
                        'price' => $basePrice + $index * $sizeStep,
                    ]);
                }
            }
        });
    }

    public function percentageDiscount(float $percent = 20, bool $running = true): static
    {
        return $this->state(fn (array $attributes) => [
            'discount_type' => DiscountType::Percentage,
            'discount_value' => $percent,
            'discount_starts_at' => $running ? now()->subDays(3) : now()->addDays(5),
            'discount_ends_at' => $running ? now()->addDays(20) : now()->addDays(15),
        ]);
    }

    public function fixedDiscount(int $amount = 100, bool $expired = false): static
    {
        return $this->state(fn (array $attributes) => [
            'discount_type' => DiscountType::Fixed,
            'discount_value' => $amount,
            'discount_starts_at' => $expired ? now()->subDays(30) : now()->subDay(),
            'discount_ends_at' => $expired ? now()->subDays(2) : null,
        ]);
    }

    public function featured(): static
    {
        return $this->state(fn (array $attributes) => ['is_featured' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ProductStatus::Inactive]);
    }

    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes) => ['stock_quantity' => 0, 'stock_status' => StockStatus::OutOfStock]);
    }
}
