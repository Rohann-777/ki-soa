<?php

namespace Database\Factories;

use App\Enums\BuildingState;
use App\Enums\BuildingType;
use App\Models\Building;
use App\Models\Farm;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Building>
 */
class BuildingFactory extends Factory
{
    public function definition(): array
    {
        $type = fake()->randomElement(BuildingType::cases());

        return [
            'farm_id' => Farm::factory(),
            'code' => strtoupper(substr($type->value, 0, 3)).'-'.fake()->unique()->numerify('###'),
            'name' => $type->label().' '.fake()->randomElement(['A', 'B', 'C', 'Nord', 'Sud']),
            'type' => $type,
            'capacity' => fake()->numberBetween(20, 200),
            'location' => fake()->randomElement(['Bloc principal', 'Bloc est', 'Près du forage', 'Bas du terrain']),
            'state' => BuildingState::Operational,
            'commissioned_on' => fake()->dateTimeBetween('-8 years', '-6 months')->format('Y-m-d'),
        ];
    }
}
