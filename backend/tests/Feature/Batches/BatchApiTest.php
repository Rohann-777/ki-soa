<?php

namespace Tests\Feature\Batches;

use App\Enums\BatchStatus;
use App\Enums\BuildingState;
use App\Models\Batch;
use App\Models\Building;
use App\Models\Farm;
use App\Models\Production;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchApiTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private Building $building;

    private Production $production;

    protected function setUp(): void
    {
        parent::setUp();

        $this->farm = Farm::factory()->create();
        $this->manager = User::factory()->manager()->for($this->farm)->create();
        $this->building = Building::factory()->for($this->farm)->create(['name' => 'Engraissement 1', 'capacity' => 100]);
        $this->production = Production::factory()->for($this->farm)->create();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'code' => 'lot-2026-09',
            'building_id' => $this->building->id,
            'production_id' => $this->production->id,
            'started_on' => '2026-09-01',
            'expected_end_on' => '2027-01-20',
            'initial_headcount' => 60,
            'initial_avg_weight_kg' => 24.5,
        ], $overrides);
    }

    public function test_le_responsable_cree_un_lot_planifie(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/batches', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.code', 'LOT-2026-09')
            ->assertJsonPath('data.status.value', 'planned')
            ->assertJsonPath('data.current_headcount', 60)
            ->assertJsonPath('data.building.name', 'Engraissement 1');
    }

    public function test_la_capacite_du_batiment_ne_peut_pas_etre_depassee(): void
    {
        Batch::factory()->for($this->farm)->create(['building_id' => $this->building->id, 'initial_headcount' => 70]);

        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/batches', $this->payload(['initial_headcount' => 31]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Capacité dépassée : Engraissement 1 compte 100 places, 70 déjà occupées ou réservées, 31 demandées.');

        $this->postJson('/api/batches', $this->payload(['initial_headcount' => 30]))->assertCreated();
    }

    public function test_les_lots_termines_liberent_leurs_places(): void
    {
        Batch::factory()->for($this->farm)->create([
            'building_id' => $this->building->id, 'initial_headcount' => 90, 'status' => BatchStatus::Completed,
        ]);

        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/batches', $this->payload(['initial_headcount' => 100]))
            ->assertCreated();
    }

    public function test_un_batiment_en_maintenance_naccueille_pas_de_lot(): void
    {
        $this->building->update(['state' => BuildingState::Maintenance]);

        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/batches', $this->payload())
            ->assertUnprocessable();
    }

    public function test_cycle_de_vie_planifie_en_cours_termine(): void
    {
        $batch = Batch::factory()->for($this->farm)->create([
            'building_id' => $this->building->id, 'status' => BatchStatus::Planned, 'started_on' => now()->subDays(10),
        ]);

        $this->actingAs($this->manager, 'sanctum');

        $this->postJson("/api/batches/{$batch->id}/start")->assertOk()->assertJsonPath('data.status.value', 'active');

        // Il reste des animaux : clôture refusée.
        $this->postJson("/api/batches/{$batch->id}/complete")->assertUnprocessable();

        $batch->forceFill(['current_headcount' => 0])->save();
        $this->postJson("/api/batches/{$batch->id}/complete", ['ended_on' => today()->toDateString()])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'completed')
            ->assertJsonPath('data.ended_on', today()->toDateString());

        // Un lot terminé ne redémarre pas.
        $this->postJson("/api/batches/{$batch->id}/start")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Transition impossible : un lot « Terminé » ne peut pas passer à « En cours ».');
    }

    public function test_le_statut_ne_se_modifie_pas_par_la_mise_a_jour(): void
    {
        $batch = Batch::factory()->for($this->farm)->create(['status' => BatchStatus::Active]);

        $this->actingAs($this->manager, 'sanctum')
            ->patchJson("/api/batches/{$batch->id}", ['status' => 'completed', 'current_headcount' => 0, 'notes' => 'RAS'])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'active')
            ->assertJsonPath('data.notes', 'RAS');
    }

    public function test_le_technicien_consulte_mais_ne_pilote_pas_les_lots(): void
    {
        $technician = User::factory()->technician()->for($this->farm)->create();
        $batch = Batch::factory()->for($this->farm)->create(['status' => BatchStatus::Planned]);

        $this->actingAs($technician, 'sanctum');

        $this->getJson('/api/batches')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/batches', $this->payload())->assertForbidden();
        $this->postJson("/api/batches/{$batch->id}/start")->assertForbidden();
    }

    public function test_seul_un_lot_planifie_sans_historique_se_supprime(): void
    {
        $planned = Batch::factory()->for($this->farm)->create(['status' => BatchStatus::Planned]);
        $active = Batch::factory()->for($this->farm)->create(['status' => BatchStatus::Active]);

        $this->actingAs($this->manager, 'sanctum');

        $this->deleteJson("/api/batches/{$active->id}")->assertConflict();
        $this->deleteJson("/api/batches/{$planned->id}")->assertNoContent();
    }

    public function test_la_liste_se_filtre_par_statut_et_batiment(): void
    {
        Batch::factory()->for($this->farm)->create(['building_id' => $this->building->id, 'status' => BatchStatus::Active]);
        Batch::factory()->for($this->farm)->create(['status' => BatchStatus::Active]);
        Batch::factory()->for($this->farm)->create(['status' => BatchStatus::Completed]);

        $this->actingAs($this->manager, 'sanctum');

        $this->getJson('/api/batches?status=active')->assertJsonCount(2, 'data');
        $this->getJson("/api/batches?status=active&building_id={$this->building->id}")->assertJsonCount(1, 'data');
    }
}
