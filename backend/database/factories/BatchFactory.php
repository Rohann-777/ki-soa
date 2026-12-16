<?php

namespace Database\Factories;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Building;
use App\Models\Farm;
use App\Models\Production;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le bâtiment et la production sont créés dans la même exploitation que le lot.
 *
 * @extends Factory<Batch>
 */
class BatchFactory extends Factory
{
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-4 months', '-1 week');

        return [
            'farm_id' => Farm::factory(),
            'building_id' => fn (array $attributes) => Building::factory()->state(['farm_id' => $attributes['farm_id']]),
            'production_id' => fn (array $attributes) => Production::factory()->state(['farm_id' => $attributes['farm_id']]),
            'code' => 'LOT-'.$start->format('Y').'-'.fake()->unique()->numerify('###'),
            'started_on' => $start->format('Y-m-d'),
            'expected_end_on' => (clone $start)->modify('+150 days')->format('Y-m-d'),
            'status' => BatchStatus::Active,
            'initial_headcount' => fake()->numberBetween(20, 120),
            'initial_avg_weight_kg' => fake()->randomFloat(2, 7, 30),
        ];
    }
}
