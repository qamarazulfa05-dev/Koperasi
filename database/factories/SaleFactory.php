<?php

namespace Database\Factories;

use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sale>
 */
class SaleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_no' => 'INV-'.now()->format('Ymd').'-'.fake()->unique()->numerify('######'),
            'kasir_id' => User::factory(),
            'total_amount' => 0,
            'paid_amount' => 0,
            'change_amount' => 0,
            'sold_at' => now(),
        ];
    }
}
