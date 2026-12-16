<?php

namespace Tests\Feature\Forecast;

use App\Enums\BatchStatus;
use App\Enums\ForecastMethod;
use App\Jobs\ComputeStockForecast;
use App\Models\Batch;
use App\Models\Input;
use App\Models\StockForecast;
use App\Models\User;
use App\Services\Feeding\FeedDistributionService;
use App\Services\Forecast\StockForecastService;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Module personnel : prévision de rupture d'aliment.
 */
class StockForecastTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Input $feed;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        // Horloge figée à midi : les distributions du jour datées à 7 h ne
        // tombent pas "dans le futur" quand la suite tourne entre 0 h et 7 h.
        $this->travelTo(today()->setTime(12, 0));

        $this->manager = User::factory()->manager()->create();
        $this->manager->farm->update(['target_coverage_days' => 30]);
        $this->feed = Input::factory()->for($this->manager->farm)->create([
            'name' => 'Aliment croissance', 'lead_time_days' => 7, 'package_size' => 50,
        ]);
        $this->batch = Batch::factory()->for($this->manager->farm)->create([
            'status' => BatchStatus::Active, 'started_on' => now()->subMonth(), 'initial_headcount' => 50,
        ]);
    }

    private function addRation(Input $input, int|float $kgPerHead): void
    {
        $this->batch->rations()->forceCreate([
            'farm_id' => $this->batch->farm_id,
            'input_id' => $input->id,
            'kg_per_head_per_day' => $kgPerHead,
            'starts_on' => now()->subMonth()->toDateString(),
        ]);
    }

    private function compute(): StockForecast
    {
        return app(StockForecastService::class)->compute($this->feed->fresh());
    }

    public function test_sans_historique_la_prevision_utilise_les_rations(): void
    {
        app(StockService::class)->receive($this->feed, 1030, 2600, $this->manager);
        $this->addRation($this->feed, 2);

        $forecast = $this->compute();

        $this->assertSame(ForecastMethod::Theoretical, $forecast->method);
        $this->assertSame('100.000', $forecast->avg_daily_consumption);            // 2 kg × 50 têtes
        $this->assertSame('10.3', $forecast->days_remaining);                      // 1 030 / 100
        $this->assertSame(today()->addDays(10)->toDateString(), $forecast->stockout_on->toDateString());
        $this->assertSame(today()->addDays(3)->toDateString(), $forecast->order_deadline_on->toDateString()); // − 7 j de délai
        // 100 × (7 + 30) − 1 030 = 2 670 kg → arrondi à 54 sacs de 50 kg
        $this->assertSame('2700.000', $forecast->suggested_order_quantity);
    }

    public function test_avec_historique_la_prevision_utilise_les_distributions_reelles(): void
    {
        app(StockService::class)->receive($this->feed, 2000, 2600, $this->manager);
        $feeding = app(FeedDistributionService::class);

        foreach (range(6, 0) as $daysAgo) {   // 7 jours de distribution à 90 kg
            $feeding->distribute($this->batch, $this->feed, 90, $this->manager, now()->subDays($daysAgo)->setTime(7, 0));
        }

        $forecast = $this->compute();

        $this->assertSame(ForecastMethod::History, $forecast->method);
        $this->assertSame('90.000', $forecast->avg_daily_consumption);
        $this->assertSame('15.2', $forecast->days_remaining);                      // (2 000 − 630) / 90
    }

    public function test_sans_consommation_prevue_rien_a_commander(): void
    {
        app(StockService::class)->receive($this->feed, 500, 2600, $this->manager);

        $forecast = $this->compute();

        $this->assertNull($forecast->days_remaining);
        $this->assertNull($forecast->stockout_on);
        $this->assertSame('0.000', $forecast->suggested_order_quantity);
    }

    public function test_une_distribution_declenche_le_recalcul_en_arriere_plan(): void
    {
        app(StockService::class)->receive($this->feed, 800, 2600, $this->manager);
        app(FeedDistributionService::class)->distribute($this->batch, $this->feed, 40, $this->manager);

        // QUEUE_CONNECTION=sync en test : le job a été exécuté immédiatement.
        $this->assertSame(1, StockForecast::withoutGlobalScopes()->where('input_id', $this->feed->id)->count());
    }

    public function test_les_demandes_rapprochees_ne_creent_quun_seul_job(): void
    {
        Queue::fake();

        ComputeStockForecast::dispatch($this->feed->id);
        ComputeStockForecast::dispatch($this->feed->id);
        ComputeStockForecast::dispatch($this->feed->id);

        Queue::assertPushed(ComputeStockForecast::class, 1);
    }

    public function test_lapi_liste_les_previsions_les_plus_urgentes_dabord(): void
    {
        $urgent = Input::factory()->for($this->manager->farm)->create(['name' => 'Aliment finition', 'lead_time_days' => 10]);
        app(StockService::class)->receive($urgent, 300, 2600, $this->manager);
        app(StockService::class)->receive($this->feed, 3000, 2600, $this->manager);

        foreach ([$this->feed, $urgent] as $input) {
            $this->addRation($input, 1);
            app(StockForecastService::class)->compute($input->fresh());
        }

        $technician = User::factory()->technician()->for($this->manager->farm)->create();

        $this->actingAs($technician, 'sanctum')
            ->getJson('/api/forecasts')
            ->assertOk()
            ->assertJsonPath('data.0.input.name', 'Aliment finition')
            ->assertJsonPath('data.0.status', 'order_now')        // 6 j de stock, 10 j de délai
            ->assertJsonPath('data.1.status', 'ok');

        $this->postJson('/api/forecasts/refresh')->assertForbidden();
        $this->actingAs($this->manager, 'sanctum')->postJson('/api/forecasts/refresh')->assertStatus(202);
    }
}
