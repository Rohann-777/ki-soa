<?php

namespace Database\Factories;

use App\Enums\InputCategory;
use App\Models\Farm;
use App\Models\Input;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le stock est toujours à 0 : une quantité ne peut apparaître que par un
 * mouvement enregistré par le StockService (sinon le journal serait incohérent).
 *
 * @extends Factory<Input>
 */
class InputFactory extends Factory
{
    public function definition(): array
    {
        return [
            'farm_id' => Farm::factory(),
            'name' => fake()->randomElement(['Aliment démarrage', 'Aliment croissance', 'Aliment finition', 'Aliment truie allaitante'])
                .' '.fake()->unique()->numerify('##'),
            'category' => InputCategory::Feed,
            'unit' => 'kg',
            'alert_threshold' => 200,
            'unit_price' => fake()->randomElement([2400, 2650, 2900, 3150]),
            'package_size' => 50,
            'lead_time_days' => fake()->numberBetween(4, 10),
            'is_active' => true,
        ];
    }

    public function medicine(): static
    {
        return $this->state(fn () => [
            'name' => 'Ivermectine '.fake()->unique()->numerify('##'),
            'category' => InputCategory::Medicine,
            'unit' => 'dose',
            'alert_threshold' => 20,
            'unit_price' => 1500,
            'package_size' => null,
        ]);
    }
}
