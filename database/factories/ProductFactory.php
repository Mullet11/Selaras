<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sku' => 'TST-'.fake()->unique()->numerify('#####'),
            'name' => 'Produk Uji '.fake()->unique()->numberBetween(1, 99999),
            'category' => 'Sembako',
            'price' => fake()->numberBetween(1, 100) * 500,
            'min_stock' => 5,
        ];
    }
}
