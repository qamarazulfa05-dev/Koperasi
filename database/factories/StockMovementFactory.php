<?php

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'sale_id' => null,
            'type' => StockMovementType::Adjustment,
            'quantity_change' => fake()->numberBetween(1, 10),
            'stock_after' => fake()->numberBetween(0, 50),
            'note' => fake()->sentence(),
        ];
    }

    public function forSale(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => StockMovementType::Sale,
            'note' => null,
        ]);
    }
}
