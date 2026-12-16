<?php

namespace Tests\Feature\Finance;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Expense;
use App\Models\Farm;
use App\Models\Input;
use App\Models\User;
use App\Services\Batches\ActivityService;
use App\Services\Batches\BatchOutputService;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceApiTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->farm = Farm::factory()->create();
        $this->manager = User::factory()->manager()->for($this->farm)->create();
        $this->batch = Batch::factory()->for($this->farm)->create([
            'status' => BatchStatus::Active, 'started_on' => now()->subMonths(5), 'initial_headcount' => 30,
        ]);
    }

    /** Scénario : achat d'aliment, vaccination payante, vente de porcs. */
    private function scenario(): void
    {
        $feed = Input::factory()->for($this->farm)->create();
        app(StockService::class)->receive($feed, 1000, 2500, $this->manager);           // 2 500 000 Ar

        app(ActivityService::class)->create($this->batch, [
            'type' => 'vaccination', 'performed_at' => now()->subDays(10), 'cost' => 150000,  // 150 000 Ar
        ], $this->manager);

        app(BatchOutputService::class)->record($this->batch, [
            'type' => 'sale', 'head_count' => 10, 'total_weight_kg' => 1100,
            'occurred_on' => today()->toDateString(), 'sale_amount' => 9350000,              // 9 350 000 Ar
        ], $this->manager);
    }

    public function test_le_resume_calcule_la_marge_simplifiee(): void
    {
        $this->scenario();

        $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/expenses', [
                'category' => 'labor', 'label' => 'Salaire gardien — novembre', 'amount' => 300000, 'spent_on' => today()->toDateString(),
            ])
            ->assertCreated()
            ->assertJsonPath('data.origin', 'manual');

        $this->getJson('/api/finance/summary')
            ->assertOk()
            ->assertJsonPath('data.expenses.total', '2950000.00')      // 2 500 000 + 150 000 + 300 000
            ->assertJsonPath('data.revenues.total', '9350000.00')
            ->assertJsonPath('data.margin', '6400000.00')
            ->assertJsonPath('data.margin_rate', '68.4')
            ->assertJsonPath('data.expenses.by_category.0.label', 'Alimentation');
    }

    public function test_le_resume_se_limite_a_une_periode(): void
    {
        $this->scenario();
        Expense::query()->update(['spent_on' => now()->subYear()->toDateString()]);

        $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/finance/summary?from='.now()->subMonth()->toDateString())
            ->assertJsonPath('data.expenses.total', '0.00')
            ->assertJsonPath('data.margin', '9350000.00');
    }

    public function test_les_finances_sont_interdites_au_technicien(): void
    {
        $technician = User::factory()->technician()->for($this->farm)->create();

        $this->actingAs($technician, 'sanctum');

        $this->getJson('/api/finance/summary')->assertForbidden();
        $this->getJson('/api/expenses')->assertForbidden();
        $this->getJson('/api/revenues')->assertForbidden();
    }

    public function test_une_depense_generee_ne_se_modifie_pas_directement(): void
    {
        $this->scenario();
        $purchase = Expense::whereNotNull('stock_movement_id')->sole();

        $this->actingAs($this->manager, 'sanctum')
            ->patchJson("/api/expenses/{$purchase->id}", ['amount' => 1])
            ->assertForbidden()
            ->assertJsonPath('message', "Cette dépense provient d'un achat d'intrant ou d'une activité : modifiez l'opération d'origine.");

        $this->getJson('/api/expenses?origin=purchase')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.can.update', false);
    }

    public function test_une_recette_de_vente_se_gere_depuis_la_sortie_du_lot(): void
    {
        $this->scenario();

        $this->actingAs($this->manager, 'sanctum');

        $id = $this->getJson('/api/revenues?origin=sale')->assertJsonCount(1, 'data')->json('data.0.id');
        $this->deleteJson("/api/revenues/{$id}")->assertForbidden();

        $this->postJson('/api/revenues', [
            'category' => 'manure_sale', 'label' => 'Vente de lisier — coopérative', 'amount' => 120000, 'received_on' => today()->toDateString(),
        ])->assertCreated()->assertJsonPath('data.origin', 'manual');
    }
}
