<?php

namespace Tests\Feature\Feeding;

use App\Enums\BatchStatus;
use App\Enums\StockMovementType;
use App\Models\Batch;
use App\Models\Farm;
use App\Models\FeedDistribution;
use App\Models\Input;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Feeding\FeedDistributionService;
use App\Services\Stock\LedgerVerifier;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Module spécialisé "Alimentation" et contrainte métier de l'affectation :
 * le stock d'aliment ne doit jamais devenir négatif lors d'une distribution.
 */
class FeedDistributionTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $technician;

    private Batch $batch;

    private Input $feed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->farm = Farm::factory()->create();
        $manager = User::factory()->manager()->for($this->farm)->create();
        $this->technician = User::factory()->technician()->for($this->farm)->create();
        $this->batch = Batch::factory()->for($this->farm)->create(['code' => 'LOT-2026-07', 'started_on' => now()->subMonth()]);
        $this->feed = Input::factory()->for($this->farm)->create(['name' => 'Aliment croissance']);

        app(StockService::class)->receive($this->feed, 120, 2600, $manager);
    }

    private function distribute(array $overrides = [])
    {
        return $this->actingAs($this->technician, 'sanctum')->postJson('/api/feed-distributions', array_merge([
            'batch_id' => $this->batch->id,
            'input_id' => $this->feed->id,
            'quantity_kg' => 45.5,
            'notes' => 'Ration du matin',
        ], $overrides));
    }

    public function test_une_distribution_diminue_le_stock_et_se_rattache_au_lot(): void
    {
        $response = $this->distribute()
            ->assertCreated()
            ->assertJsonPath('data.quantity_kg', '45.500')
            ->assertJsonPath('data.batch.code', 'LOT-2026-07')
            ->assertJsonPath('data.stock_movement.stock_after', '74.500');

        $this->assertSame('74.500', $this->feed->fresh()->quantity_available);

        $movement = StockMovement::latest('id')->first();
        $this->assertSame(StockMovementType::Consumption, $movement->type);
        $this->assertSame('-45.500', $movement->quantity);
        $this->assertSame('2600.00', $movement->unit_price);   // valorisée au dernier prix d'achat
        $this->assertSame($this->batch->id, $movement->batch_id);
        $this->assertSame($movement->id, FeedDistribution::sole()->stock_movement_id);
        $this->assertSame($movement->hash, $response->json('data.stock_movement.hash'));

        $this->assertTrue(app(LedgerVerifier::class)->verify($this->feed)->isIntact());
    }

    public function test_une_distribution_superieure_au_stock_est_refusee(): void
    {
        $this->distribute(['quantity_kg' => 120.001])
            ->assertUnprocessable()
            ->assertJsonPath('available', '120.000')
            ->assertJsonPath('requested', '120.001');

        $this->assertSame('120.000', $this->feed->fresh()->quantity_available);
        $this->assertSame(0, FeedDistribution::count());
        $this->assertSame(1, StockMovement::count());   // seulement la réception
    }

    public function test_on_peut_distribuer_exactement_tout_le_stock(): void
    {
        $this->distribute(['quantity_kg' => 120])->assertCreated();

        $this->assertSame('0.000', $this->feed->fresh()->quantity_available);
    }

    public function test_deux_distributions_successives_ne_peuvent_pas_depasser_le_stock(): void
    {
        $this->distribute(['quantity_kg' => 70])->assertCreated();
        $this->distribute(['quantity_kg' => 70])->assertUnprocessable();

        $this->assertSame('50.000', $this->feed->fresh()->quantity_available);
    }

    public function test_une_panne_apres_le_mouvement_annule_les_quatre_etapes(): void
    {
        // Panne au moment de rattacher la consommation au lot (étape 4).
        FeedDistribution::creating(fn () => throw new RuntimeException('Panne simulée'));

        try {
            app(FeedDistributionService::class)
                ->distribute($this->batch, $this->feed, 30, $this->technician);
            $this->fail('La panne simulée aurait dû interrompre la distribution.');
        } catch (RuntimeException) {
        }

        $this->assertSame('120.000', $this->feed->fresh()->quantity_available);
        $this->assertSame(1, StockMovement::count());
        $this->assertTrue(app(LedgerVerifier::class)->verify($this->feed)->isIntact());
    }

    public function test_un_intrant_qui_nest_pas_un_aliment_ne_peut_pas_etre_distribue(): void
    {
        $medicine = Input::factory()->medicine()->for($this->farm)->create();

        $this->distribute(['input_id' => $medicine->id])
            ->assertUnprocessable()
            ->assertJsonPath('message', "« {$medicine->name} » n'est pas un aliment : il ne peut pas être distribué.");
    }

    public function test_un_lot_termine_ne_recoit_plus_daliment(): void
    {
        $this->batch->update(['status' => BatchStatus::Completed]);

        $this->distribute()->assertUnprocessable();
        $this->assertSame(0, FeedDistribution::count());
    }

    public function test_une_distribution_ne_peut_pas_etre_datee_dans_le_futur(): void
    {
        $this->distribute(['distributed_at' => now()->addDay()->toDateTimeString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('distributed_at');
    }

    public function test_le_lot_dune_autre_exploitation_est_introuvable(): void
    {
        $otherBatch = Batch::factory()->create();

        $this->distribute(['batch_id' => $otherBatch->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['batch_id' => 'Ce lot est introuvable dans votre exploitation.']);
    }

    public function test_la_liste_se_filtre_se_trie_et_se_pagine(): void
    {
        $otherBatch = Batch::factory()->for($this->farm)->create(['code' => 'LOT-2026-08', 'started_on' => now()->subMonth()]);

        $this->distribute(['quantity_kg' => 10]);
        $this->distribute(['quantity_kg' => 30]);
        $this->distribute(['batch_id' => $otherBatch->id, 'quantity_kg' => 20]);

        $this->getJson("/api/feed-distributions?batch_id={$this->batch->id}&sort=-quantity_kg")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.quantity_kg', '30.000')
            ->assertJsonPath('data.1.quantity_kg', '10.000');

        $this->getJson('/api/feed-distributions?search=LOT-2026-08')->assertJsonCount(1, 'data');

        $this->getJson('/api/feed-distributions?per_page=2')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }
}
