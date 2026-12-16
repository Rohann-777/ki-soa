<?php

namespace Tests\Feature\Buildings;

use App\Models\Batch;
use App\Models\Building;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuildingManagementTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->farm = Farm::factory()->create();
        $this->manager = User::factory()->manager()->for($this->farm)->create();
        $this->technician = User::factory()->technician()->for($this->farm)->create();
    }

    public function test_le_responsable_cree_un_batiment(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/buildings', [
                'code' => 'mat-02',
                'name' => 'Maternité 2',
                'type' => 'farrowing',
                'capacity' => 16,
                'commissioned_on' => '2024-03-01',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'MAT-02')            // normalisé en majuscules
            ->assertJsonPath('data.type.label', 'Maternité')
            ->assertJsonPath('data.state.value', 'operational');  // valeur par défaut
    }

    public function test_les_donnees_invalides_sont_refusees(): void
    {
        Building::factory()->for($this->farm)->create(['code' => 'ENG-01']);

        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/buildings', [
                'code' => 'ENG-01',
                'type' => 'piscine',
                'capacity' => 0,
                'commissioned_on' => now()->addYear()->toDateString(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'name', 'type', 'capacity', 'commissioned_on']);
    }

    public function test_le_technicien_consulte_mais_ne_modifie_pas(): void
    {
        $building = Building::factory()->for($this->farm)->create();

        $this->actingAs($this->technician, 'sanctum');

        $this->getJson('/api/buildings')->assertOk()
            ->assertJsonPath('data.0.can.update', false);
        $this->getJson("/api/buildings/{$building->id}")->assertOk();

        $this->postJson('/api/buildings', [
            'code' => 'X-1', 'name' => 'X', 'type' => 'nursery', 'capacity' => 10,
        ])->assertForbidden();
        $this->patchJson("/api/buildings/{$building->id}", ['name' => 'Y'])->assertForbidden();
        $this->deleteJson("/api/buildings/{$building->id}")->assertForbidden();
    }

    public function test_un_batiment_ayant_heberge_des_lots_ne_peut_pas_etre_supprime(): void
    {
        $building = Building::factory()->for($this->farm)->create();
        Batch::factory()->for($this->farm)->create(['building_id' => $building->id]);

        $this->actingAs($this->manager, 'sanctum')
            ->deleteJson("/api/buildings/{$building->id}")
            ->assertConflict();

        $this->assertDatabaseHas('buildings', ['id' => $building->id]);
    }

    public function test_un_batiment_sans_historique_peut_etre_supprime(): void
    {
        $building = Building::factory()->for($this->farm)->create();

        $this->actingAs($this->manager, 'sanctum')
            ->deleteJson("/api/buildings/{$building->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('buildings', ['id' => $building->id]);
    }

    public function test_la_liste_se_filtre_et_se_recherche(): void
    {
        Building::factory()->for($this->farm)->create(['code' => 'MAT-01', 'name' => 'Maternité A', 'type' => 'farrowing']);
        Building::factory()->for($this->farm)->create(['code' => 'ENG-01', 'name' => 'Engraissement A', 'type' => 'finishing']);
        Building::factory()->for($this->farm)->create(['code' => 'ENG-02', 'name' => 'Engraissement B', 'type' => 'finishing']);

        $this->actingAs($this->manager, 'sanctum');

        $this->getJson('/api/buildings?type=finishing')->assertJsonCount(2, 'data');
        $this->getJson('/api/buildings?search=mat')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'MAT-01');
    }
}
