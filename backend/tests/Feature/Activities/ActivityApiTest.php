<?php

namespace Tests\Feature\Activities;

use App\Enums\BatchStatus;
use App\Enums\ExpenseCategory;
use App\Models\Activity;
use App\Models\Batch;
use App\Models\Building;
use App\Models\Expense;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityApiTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private User $technician;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->farm = Farm::factory()->create();
        $this->manager = User::factory()->manager()->for($this->farm)->create();
        $this->technician = User::factory()->technician()->for($this->farm)->create(['name' => 'Fara']);
        $this->batch = Batch::factory()->for($this->farm)->create([
            'code' => 'LOT-2026-03', 'status' => BatchStatus::Active, 'started_on' => now()->subMonths(2),
        ]);
    }

    private function record(User $as, array $overrides = [])
    {
        return $this->actingAs($as, 'sanctum')->postJson('/api/activities', array_merge([
            'batch_id' => $this->batch->id,
            'type' => 'vaccination',
            'performed_at' => now()->subHour()->toDateTimeString(),
            'description' => 'Rappel rouget',
            'cost' => 45000,
        ], $overrides));
    }

    public function test_une_activite_avec_un_cout_cree_une_depense_liee(): void
    {
        $id = $this->record($this->technician)
            ->assertCreated()
            ->assertJsonPath('data.user.name', 'Fara')
            ->assertJsonPath('data.batch.code', 'LOT-2026-03')
            ->json('data.id');

        $expense = Expense::sole();
        $this->assertSame($id, $expense->activity_id);
        $this->assertSame(ExpenseCategory::Health, $expense->category);
        $this->assertSame('45000.00', $expense->amount);
        $this->assertSame($this->batch->id, $expense->batch_id);
    }

    public function test_la_depense_suit_les_modifications_du_cout(): void
    {
        $id = $this->record($this->manager)->json('data.id');

        $this->patchJson("/api/activities/{$id}", ['cost' => 52000])->assertOk();
        $this->assertSame('52000.00', Expense::sole()->amount);

        $this->patchJson("/api/activities/{$id}", ['cost' => 0])->assertOk();
        $this->assertSame(0, Expense::count());

        $this->patchJson("/api/activities/{$id}", ['cost' => 10000])->assertOk();
        $this->deleteJson("/api/activities/{$id}")->assertNoContent();
        $this->assertSame(0, Expense::count());
    }

    public function test_un_technicien_ne_saisit_quen_son_nom(): void
    {
        $this->record($this->technician, ['user_id' => $this->manager->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');

        // Le responsable peut saisir pour un technicien.
        $this->record($this->manager, ['user_id' => $this->technician->id])
            ->assertCreated()
            ->assertJsonPath('data.user.name', 'Fara');
    }

    public function test_un_technicien_corrige_sa_saisie_pendant_48h_seulement(): void
    {
        $id = $this->record($this->technician)->json('data.id');
        $this->patchJson("/api/activities/{$id}", ['description' => 'Rappel rouget + parvovirose'])->assertOk();

        $this->travel(49)->hours();
        $this->patchJson("/api/activities/{$id}", ['description' => 'Trop tard'])->assertForbidden();

        // Ni l'activité d'un autre.
        $other = Activity::factory()->create(['farm_id' => $this->farm->id, 'batch_id' => $this->batch->id, 'user_id' => $this->manager->id]);
        $this->patchJson("/api/activities/{$other->id}", ['description' => 'X'])->assertForbidden();
    }

    public function test_un_lot_termine_nenregistre_plus_dactivite(): void
    {
        $this->batch->update(['status' => BatchStatus::Completed]);

        $this->record($this->manager)->assertUnprocessable();
    }

    public function test_recherche_filtres_tri_et_pagination(): void
    {
        $building = Building::factory()->for($this->farm)->create();
        $otherBatch = Batch::factory()->for($this->farm)->create([
            'code' => 'LOT-2026-04', 'building_id' => $building->id, 'status' => BatchStatus::Active, 'started_on' => now()->subMonth(),
        ]);

        $make = fn (array $a) => Activity::factory()->create(array_merge(['farm_id' => $this->farm->id], $a));
        $make(['batch_id' => $this->batch->id, 'user_id' => $this->technician->id, 'type' => 'cleaning', 'performed_at' => now()->subDays(20), 'cost' => 5000, 'description' => 'Désinfection chaux vive']);
        $make(['batch_id' => $this->batch->id, 'user_id' => $this->manager->id, 'type' => 'weighing', 'performed_at' => now()->subDays(3), 'cost' => 0]);
        $make(['batch_id' => $otherBatch->id, 'user_id' => $this->technician->id, 'type' => 'cleaning', 'performed_at' => now()->subDays(2), 'cost' => 8000]);

        $this->actingAs($this->manager, 'sanctum');

        $this->getJson("/api/activities?batch_id={$this->batch->id}")->assertJsonCount(2, 'data');
        $this->getJson("/api/activities?building_id={$building->id}")->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.batch.code', 'LOT-2026-04');
        $this->getJson('/api/activities?from='.now()->subDays(5)->toDateString().'&to='.today()->toDateString())->assertJsonCount(2, 'data');
        $this->getJson('/api/activities?type=cleaning')->assertJsonCount(2, 'data');
        $this->getJson("/api/activities?user_id={$this->technician->id}")->assertJsonCount(2, 'data');
        $this->getJson('/api/activities?search=chaux')->assertJsonCount(1, 'data');
        $this->getJson('/api/activities?sort=-cost')->assertJsonPath('data.0.cost', '8000.00');
        $this->getJson('/api/activities?per_page=2&page=2')->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 3);
    }
}
