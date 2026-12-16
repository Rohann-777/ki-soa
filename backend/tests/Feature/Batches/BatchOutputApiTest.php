<?php

namespace Tests\Feature\Batches;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Farm;
use App\Models\Revenue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchOutputApiTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $technician;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $farm = Farm::factory()->create();
        $this->manager = User::factory()->manager()->for($farm)->create();
        $this->technician = User::factory()->technician()->for($farm)->create();
        $this->batch = Batch::factory()->for($farm)->create([
            'code' => 'LOT-2026-05', 'status' => BatchStatus::Active,
            'started_on' => now()->subMonths(4), 'initial_headcount' => 40,
        ]);
    }

    private function url(): string
    {
        return "/api/batches/{$this->batch->id}/outputs";
    }

    public function test_une_vente_diminue_leffectif_et_cree_la_recette(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson($this->url(), [
                'type' => 'sale', 'head_count' => 15, 'total_weight_kg' => 1650,
                'occurred_on' => today()->toDateString(), 'sale_amount' => 13200000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.avg_weight_kg', '110.0')
            ->assertJsonPath('data.revenue.amount', '13200000.00');

        $this->assertSame(25, $this->batch->fresh()->current_headcount);

        $revenue = Revenue::sole();
        $this->assertSame($this->batch->id, $revenue->batch_id);
        $this->assertSame('Vente de 15 animal(aux) (1 650,0 kg) — lot LOT-2026-05', $revenue->label);
    }

    public function test_le_technicien_enregistre_une_mortalite_avec_sa_cause(): void
    {
        $this->actingAs($this->technician, 'sanctum');

        $this->postJson($this->url(), ['type' => 'mortality', 'head_count' => 1, 'occurred_on' => today()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('notes');

        $this->postJson($this->url(), [
            'type' => 'mortality', 'head_count' => 1, 'occurred_on' => today()->toDateString(),
            'notes' => 'Diarrhée, abattement depuis 2 jours',
        ])->assertCreated();

        $this->assertSame(39, $this->batch->fresh()->current_headcount);
    }

    public function test_le_technicien_ne_peut_pas_vendre(): void
    {
        $this->actingAs($this->technician, 'sanctum')
            ->postJson($this->url(), [
                'type' => 'sale', 'head_count' => 5, 'total_weight_kg' => 550,
                'occurred_on' => today()->toDateString(), 'sale_amount' => 4000000,
            ])
            ->assertForbidden();
    }

    public function test_on_ne_sort_pas_plus_danimaux_quil_ny_en_a(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson($this->url(), ['type' => 'culling', 'head_count' => 41, 'occurred_on' => today()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonPath('message', "Le lot LOT-2026-05 ne compte que 40 animal(aux) : impossible d'en sortir 41.");

        $this->assertSame(40, $this->batch->fresh()->current_headcount);
    }

    public function test_une_vente_exige_poids_et_montant(): void
    {
        $this->actingAs($this->manager, 'sanctum')
            ->postJson($this->url(), ['type' => 'sale', 'head_count' => 2, 'occurred_on' => today()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['total_weight_kg', 'sale_amount']);
    }

    public function test_lannulation_restaure_leffectif_et_supprime_la_recette(): void
    {
        $this->actingAs($this->manager, 'sanctum');

        $id = $this->postJson($this->url(), [
            'type' => 'sale', 'head_count' => 10, 'total_weight_kg' => 1080,
            'occurred_on' => today()->toDateString(), 'sale_amount' => 8600000,
        ])->json('data.id');

        $this->deleteJson("/api/outputs/{$id}")->assertNoContent();

        $this->assertSame(40, $this->batch->fresh()->current_headcount);
        $this->assertSame(0, Revenue::count());
    }

    public function test_un_lot_non_actif_nenregistre_pas_de_sortie(): void
    {
        $this->batch->update(['status' => BatchStatus::Planned]);

        $this->actingAs($this->manager, 'sanctum')
            ->postJson($this->url(), ['type' => 'culling', 'head_count' => 1, 'occurred_on' => today()->toDateString()])
            ->assertUnprocessable();
    }
}
