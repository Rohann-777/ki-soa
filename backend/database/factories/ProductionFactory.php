<?php

namespace Database\Factories;

use App\Models\Farm;
use App\Models\Production;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Production>
 */
class ProductionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'farm_id' => Farm::factory(),
            // Suffixe numérique : le nom est unique par exploitation.
            'name' => fake()->randomElement(['Porc charcutier', 'Porcelet sevré', 'Cochette de renouvellement'])
                .' '.fake()->unique()->numerify('##'),
            'unit' => 'tête',
            'description' => null,
        ];
    }
}
