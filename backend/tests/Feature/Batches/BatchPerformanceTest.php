<?php

namespace Tests\Feature\Batches;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Farm;
use App\Models\Input;
use App\Models\User;
use App\Services\Batches\ActivityService;
use App\Services\Batches\BatchOutputService;
use App\Services\Batches\BatchService;
use App\Services\Feeding\FeedDistributionService;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private Input $feed;

    protected function setUp(): void
    {
        parent::setUp();

        $this->farm = Farm::factory()->create();
        $this->manager = User::factory()->manager()->for($this->farm)->create();
        $this->feed = Input::factory()->for($this->farm)->create();
        app(StockService::class)->receive($this->feed, 20000, 2500, $this->manager);
    }

    /**
     * Cycle complet d'un lot de 20 porcelets de 25 kg : alimentation,
     * vaccination, 1 mortalité, vente des 19 autres, clôture.
     */
    private function runBatch(string $code, string $feedKg, string $saleAmount): Batch
    {
        $batch = Batch::factory()->for($this->farm)->create([
            'code' => $code, 'status' => BatchStatus::Active, 'started_on' => now()->subMonths(4),
            'initial_headcount' => 20, 'initial_avg_weight_kg' => 25,
        ]);

        app(FeedDistributionService::class)->distribute($batch, $this->feed, $feedKg, $this->manager, now()->subMonth());
        app(ActivityService::class)->create($batch, ['type' => 'vaccination', 'performed_at' => now()->subMonths(3), 'cost' => 100000], $this->manager);

        $outputs = app(BatchOutputService::class);
        $outputs->record($batch, ['type' => 'mortality', 'head_count' => 1, 'occurred_on' => now()->subMonths(2)->toDateString(), 'notes' => 'Pneumonie'], $this->manager);
        $outputs->record($batch, ['type' => 'sale', 'head_count' => 19, 'total_weight_kg' => 2090, 'occurred_on' => today()->toDateString(), 'sale_amount' => $saleAmount], $this->manager);

        return app(BatchService::class)->complete($batch, today());
    }

    public function test_les_indicateurs_dun_lot_termine(): void
    {
        $batch = $this->runBatch('LOT-2026-01', '4000', '17100000');

        $this->actingAs($this->manager, 'sanctum')
            ->getJson("/api/batches/{$batch->id}/performance")
            ->assertOk()
            ->assertJsonPath('data.technical.mortality_rate', '5.0')          // 1 / 20
            ->assertJsonPath('data.technical.avg_sale_weight_kg', '110.0')    // 2 090 / 19
            ->assertJsonPath('data.technical.feed_per_head_kg', '200.0')      // 4 000 / 20
            ->assertJsonPath('data.technical.feed_conversion_ratio', '2.48')  // 4 000 / (2 090 − 19 × 25)
            ->assertJsonPath('data.economics.feed_cost', '10000000.00')       // 4 000 kg × 2 500 Ar
            ->assertJsonPath('data.economics.direct_expenses', '100000.00')
            ->assertJsonPath('data.economics.margin', '7000000.00')
            ->assertJsonPath('data.economics.margin_per_head_sold', '368421.05');
    }

    public function test_le_classement_place_la_meilleure_campagne_en_tete(): void
    {
        $this->runBatch('LOT-2026-01', '4000', '17100000');
        $this->runBatch('LOT-2026-02', '3600', '17500000');   // moins d'aliment, vendu plus cher

        $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/batches/performance')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.batch.code', 'LOT-2026-02')
            ->assertJsonPath('data.1.batch.code', 'LOT-2026-01');
    }

    public function test_les_resultats_sont_reserves_au_responsable(): void
    {
        $batch = Batch::factory()->for($this->farm)->create();
        $technician = User::factory()->technician()->for($this->farm)->create();

        $this->actingAs($technician, 'sanctum')
            ->getJson("/api/batches/{$batch->id}/performance")
            ->assertForbidden();
    }
}
