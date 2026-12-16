<?php

namespace Tests\Feature\Batches;

use App\Models\Batch;
use App\Models\Farm;
use App\Models\Production;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_responsable_gere_les_productions_de_son_exploitation(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager, 'sanctum');

        $id = $this->postJson('/api/productions', ['name' => 'Porc charcutier', 'unit' => 'tête'])
            ->assertCreated()->json('data.id');

        $this->postJson('/api/productions', ['name' => 'Porc charcutier', 'unit' => 'tête'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->patchJson("/api/productions/{$id}", ['description' => 'Engraissement de 25 à 110 kg'])->assertOk();
        $this->getJson('/api/productions')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_une_production_utilisee_par_un_lot_ne_peut_pas_etre_supprimee(): void
    {
        $farm = Farm::factory()->create();
        $manager = User::factory()->manager()->for($farm)->create();
        $batch = Batch::factory()->for($farm)->create();

        $this->actingAs($manager, 'sanctum')
            ->deleteJson("/api/productions/{$batch->production_id}")
            ->assertConflict();
    }

    public function test_le_technicien_ne_cree_pas_de_production(): void
    {
        $this->actingAs(User::factory()->technician()->create(), 'sanctum')
            ->postJson('/api/productions', ['name' => 'Porcelet sevré', 'unit' => 'tête'])
            ->assertForbidden();

        $this->assertSame(0, Production::withoutGlobalScopes()->count());
    }
}
