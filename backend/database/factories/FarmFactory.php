<?php

namespace Database\Factories;

use App\Enums\FarmStatus;
use App\Enums\FarmType;
use App\Models\Farm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Farm>
 */
class FarmFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Ferme '.fake()->unique()->lastName(),
            'location' => fake()->randomElement([
                'Antsirabe', 'Ambatolampy', 'Ambositra', 'Fianarantsoa',
                'Behenjy', 'Manjakandriana', 'Arivonimamo', 'Miarinarivo',
            ]),
            'type' => fake()->randomElement(FarmType::cases()),
            'capacity' => fake()->numberBetween(80, 600),
            'status' => FarmStatus::Active,
            'target_coverage_days' => 30,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => FarmStatus::Suspended]);
    }
}
