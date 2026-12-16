<?php

namespace Tests\Feature\Tenancy;

use App\Models\Building;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Règle critique (sections 17 et 27 du cahier des charges) :
 * un utilisateur de l'exploitation A ne peut ni consulter ni modifier
 * les données de l'exploitation B.
 */
class FarmIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $managerA;

    private Building $buildingA;

    private Building $buildingB;

    protected function setUp(): void
    {
        parent::setUp();

        $farmA = Farm::factory()->create(['name' => 'Ferme Andrianina']);
        $farmB = Farm::factory()->create(['name' => 'Ferme Voahangy']);

        $this->managerA = User::factory()->manager()->for($farmA)->create();
        $this->buildingA = Building::factory()->for($farmA)->create(['code' => 'ENG-A1']);
        $this->buildingB = Building::factory()->for($farmB)->create(['code' => 'ENG-B1', 'name' => 'Bâtiment de B']);
    }

    public function test_la_liste_ne_contient_que_les_donnees_de_son_exploitation(): void
    {
        $this->actingAs($this->managerA, 'sanctum')
            ->getJson('/api/buildings')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'ENG-A1');
    }

    public function test_consulter_une_donnee_dune_autre_exploitation_renvoie_404(): void
    {
        $this->actingAs($this->managerA, 'sanctum')
            ->getJson("/api/buildings/{$this->buildingB->id}")
            ->assertNotFound();
    }

    public function test_modifier_une_donnee_dune_autre_exploitation_est_impossible(): void
    {
        $this->actingAs($this->managerA, 'sanctum')
            ->patchJson("/api/buildings/{$this->buildingB->id}", ['name' => 'Piraté'])
            ->assertNotFound();

        $this->assertDatabaseHas('buildings', ['id' => $this->buildingB->id, 'name' => 'Bâtiment de B']);
    }

    public function test_supprimer_une_donnee_dune_autre_exploitation_est_impossible(): void
    {
        $this->actingAs($this->managerA, 'sanctum')
            ->deleteJson("/api/buildings/{$this->buildingB->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('buildings', ['id' => $this->buildingB->id]);
    }

    public function test_un_farm_id_envoye_par_le_client_est_ignore(): void
    {
        $this->actingAs($this->managerA, 'sanctum')
            ->postJson('/api/buildings', [
                'farm_id' => $this->buildingB->farm_id,   // tentative d'écrire chez B
                'code' => 'MAT-01',
                'name' => 'Maternité',
                'type' => 'farrowing',
                'capacity' => 24,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('buildings', ['code' => 'MAT-01', 'farm_id' => $this->managerA->farm_id]);
    }

    public function test_le_meme_code_peut_exister_dans_deux_exploitations(): void
    {
        $this->actingAs($this->managerA, 'sanctum')
            ->postJson('/api/buildings', [
                'code' => 'ENG-B1',  // déjà utilisé par B, libre chez A
                'name' => 'Engraissement',
                'type' => 'finishing',
                'capacity' => 60,
            ])
            ->assertCreated();
    }

    public function test_le_scope_global_filtre_aussi_les_requetes_eloquent_directes(): void
    {
        $this->actingAs($this->managerA, 'sanctum');

        $this->assertSame([$this->buildingA->id], Building::pluck('id')->all());
        $this->assertNull(Building::find($this->buildingB->id));
    }

    public function test_ladministrateur_na_pas_acces_aux_donnees_delevage(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/buildings')
            ->assertForbidden();
    }
}
