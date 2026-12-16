<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OptionsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_listes_de_valeurs_viennent_des_enums(): void
    {
        $this->actingAs(User::factory()->technician()->create(), 'sanctum')
            ->getJson('/api/options')
            ->assertOk()
            ->assertJsonPath('data.input_categories.0', ['value' => 'feed', 'label' => 'Aliment'])
            ->assertJsonPath('data.batch_output_types.1.label', 'Mortalité')
            ->assertJsonStructure(['data' => ['building_types', 'activity_types', 'expense_categories', 'revenue_categories']]);
    }

    public function test_les_options_exigent_une_connexion(): void
    {
        $this->getJson('/api/options')->assertUnauthorized();
    }
}
