<?php

namespace Database\Factories;

use App\Enums\AddressType;
use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerAddress>
 */
class CustomerAddressFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => AddressType::Shipping,
            'label' => fake()->randomElement(['Home', 'Office', null]),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => '+8801'.fake()->numerify('#########'),
            'address_line_1' => fake()->streetAddress(),
            'city' => fake()->randomElement(['Dhaka', 'Chattogram', 'Sylhet', 'Khulna', 'Rajshahi']),
            'country' => 'BD',
            'is_default' => false,
        ];
    }

    public function billing(): static
    {
        return $this->state(fn (array $attributes) => ['type' => AddressType::Billing]);
    }
}
