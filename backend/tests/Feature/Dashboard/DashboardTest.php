<?php

namespace Tests\Feature\Dashboard;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\Building;
use App\Models\Farm;
use App\Models\Input;
use App\Models\User;
use App\Services\Batches\ActivityService;
use App\Services\Batches\BatchOutputService;
use App\Services\Feeding\FeedDistributionService;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    private User $manager;

    private Batch $batch;

    private Input $feed;

    protected function setUp(): void
    {
        parent::setUp();

        // Horloge figée à midi : les distributions du jour datées à 7 h ne
        // tombent pas "dans le futur" quand la suite tourne entre 0 h et 7 h.
        $this->travelTo(today()->setTime(12, 0));

        $this->farm = Farm::factory()->create();
        $this->manager = User::factory()->manager()->for($this->farm)->create();
        $building = Building::factory()->for($this->farm)->create(['capacity' => 100]);
        $this->batch = Batch::factory()->for($this->farm)->create([
            'building_id' => $building->id, 'status' => BatchStatus::Active,
            'started_on' => now()->subMonth(), 'initial_headcount' => 40,
        ]);
        $this->feed = Input::factory()->for($this->farm)->create(['name' => 'Provende croissance', 'alert_threshold' => 300]);

        app(StockService::class)->receive($this->feed, 1000, 2400, $this->manager);
        $this->batch->rations()->forceCreate([
            'farm_id' => $this->farm->id, 'input_id' => $this->feed->id,
            'kg_per_head_per_day' => 1.5, 'starts_on' => now()->subMonth()->toDateString(),
        ]);
    }

    public function test_le_tableau_de_bord_du_responsable(): void
    {
        $feeding = app(FeedDistributionService::class);
        foreach (range(6, 0) as $daysAgo) {
            $feeding->distribute($this->batch, $this->feed, 60, $this->manager, now()->subDays($daysAgo)->setTime(7, 0));
        }
        app(BatchOutputService::class)->record($this->batch, [
            'type' => 'mortality', 'head_count' => 2, 'occurred_on' => today()->toDateString(), 'notes' => 'Pneumonie',
        ], $this->manager);
        app(ActivityService::class)->create($this->batch, ['type' => 'weighing', 'performed_at' => now()->subHour()], $this->manager);

        $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.batches.active', 1)
            ->assertJsonPath('data.batches.animals', 38)
            ->assertJsonPath('data.production_units.capacity', 100)
            ->assertJsonPath('data.stocks.items.0.quantity_available', '580.000')     // 1 000 − 7 × 60
            ->assertJsonPath('data.recent_activities.0.type', 'Pesée')
            ->assertJsonPath('data.indicators.occupancy_rate', '38.0')               // 38 / 100
            ->assertJsonPath('data.indicators.mortality_rate_active_batches', '5.0') // 2 / 40
            ->assertJsonPath('data.indicators.ration_compliance_7d', '105.3')        // 420 / (1,5 × 38 × 7)
            ->assertJsonPath('data.finance.year_to_date.expenses', '2400000.00')
            ->assertJsonStructure(['data' => ['finance' => ['month_to_date', 'monthly'], 'alerts', 'next_stockout', 'unread_notifications']]);
    }

    public function test_le_technicien_na_pas_la_partie_financiere(): void
    {
        $technician = User::factory()->technician()->for($this->farm)->create();

        $this->actingAs($technician, 'sanctum')
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonMissingPath('data.finance')
            ->assertJsonPath('data.batches.active', 1);
    }

    public function test_le_tableau_de_bord_se_met_a_jour_apres_une_distribution(): void
    {
        $this->actingAs($this->manager, 'sanctum');

        $this->getJson('/api/dashboard')->assertJsonPath('data.stocks.items.0.quantity_available', '1000.000');

        app(FeedDistributionService::class)->distribute($this->batch, $this->feed, 750, $this->manager);

        $this->getJson('/api/dashboard')
            ->assertJsonPath('data.stocks.items.0.quantity_available', '250.000')
            ->assertJsonPath('data.alerts.critical_stocks.0.name', 'Provende croissance')
            ->assertJsonPath('data.unread_notifications', 1);   // alerte de stock critique
    }
}
