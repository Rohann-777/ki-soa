<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Batch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Pour garder la cohérence, préciser farm_id, batch_id et user_id
 * d'une même exploitation.
 *
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    public function definition(): array
    {
        // Les attributs sont résolus dans l'ordre : le lot d'abord, puis son exploitation.
        return [
            'batch_id' => Batch::factory(),
            'farm_id' => fn (array $a) => Batch::withoutGlobalScopes()->find($a['batch_id'])->farm_id,
            'user_id' => fn (array $a) => User::factory()->state(['farm_id' => $a['farm_id']]),
            'type' => fake()->randomElement(ActivityType::cases()),
            'performed_at' => fake()->dateTimeBetween('-1 month', '-1 hour'),
            'description' => fake()->optional()->sentence(),
            'cost' => 0,
        ];
    }
}
