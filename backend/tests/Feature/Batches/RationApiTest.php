<?php

namespace Tests\Feature\Batches;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Farm;
use App\Models\Input;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RationApiTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Batch $batch;

    private Input $feed;

    protected function setUp(): void
    {
        parent::setUp();

        $farm = Farm::factory()->create();
        $this->manager = User::factory()->manager()->for($farm)->create();
        $this->batch = Batch::factory()->for($farm)->create([
            'status' => BatchStatus::Active, 'started_on' => now()->subDays(20), 'initial_headcount' => 50,
        ]);
        $this->feed = Input::factory()->for($farm)->create();
    }

    private function addRation(array $overrides = [])
    {
        return $this->actingAs($this->manager, 'sanctum')->postJson("/api/batches/{$this->batch->id}/rations", array_merge([
            'input_id' => $this->feed->id,
            'kg_per_head_per_day' => 1.8,
            'starts_on' => now()->subDays(20)->toDateString(),
        ], $overrides));
    }

    public function test_une_ration_en_vigueur_donne_le_besoin_du_jour_du_lot(): void
    {
        $this->addRation()
            ->assertCreated()
            ->assertJsonPath('data.in_effect', true)
            ->assertJsonPath('data.daily_need_kg', '90.000');   // 1,8 kg × 50 têtes
    }

    public function test_deux_rations_du_meme_aliment_ne_se_chevauchent_pas(): void
    {
        $this->addRation(['ends_on' => now()->subDays(5)->toDateString()])->assertCreated();

        // Chevauchement : commence avant la fin de la première.
        $this->addRation(['starts_on' => now()->subDays(6)->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('starts_on');

        // Prend le relais le lendemain : accepté (changement de stade).
        $this->addRation(['starts_on' => now()->subDays(4)->toDateString(), 'kg_per_head_per_day' => 2.4])
            ->assertCreated();
    }

    public function test_une_ration_ne_contient_que_de_laliment(): void
    {
        $medicine = Input::factory()->medicine()->for($this->manager->farm)->create();

        $this->addRation(['input_id' => $medicine->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('input_id');
    }

    public function test_le_plan_dun_lot_termine_est_fige(): void
    {
        $this->batch->update(['status' => BatchStatus::Completed]);

        $this->addRation()->assertUnprocessable()->assertJsonValidationErrors('batch');
    }

    public function test_le_technicien_consulte_le_plan_sans_le_modifier(): void
    {
        $this->addRation()->assertCreated();
        $technician = User::factory()->technician()->for($this->manager->farm)->create();

        $this->actingAs($technician, 'sanctum');

        $this->getJson("/api/batches/{$this->batch->id}/rations")->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/batches/{$this->batch->id}/rations", [
            'input_id' => $this->feed->id, 'kg_per_head_per_day' => 2, 'starts_on' => today()->toDateString(),
        ])->assertForbidden();
    }
}
