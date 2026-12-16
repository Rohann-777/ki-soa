<?php

namespace Tests\Feature\Stock;

use App\Enums\BatchStatus;
use App\Events\StockCritical;
use App\Events\StockMovementRecorded;
use App\Models\Batch;
use App\Models\FeedDistribution;
use App\Models\Input;
use App\Models\User;
use App\Notifications\CriticalStockNotification;
use App\Services\Feeding\FeedDistributionService;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

class StockEventsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Input $feed;

    private Batch $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->manager()->create();
        $this->feed = Input::factory()->for($this->manager->farm)->create(['name' => 'NPK porc', 'alert_threshold' => 200]);
        $this->batch = Batch::factory()->for($this->manager->farm)->create(['status' => BatchStatus::Active, 'started_on' => now()->subWeek()]);
        app(StockService::class)->receive($this->feed, 500, 2600, $this->manager);
    }

    private function distribute(int $kg): void
    {
        app(FeedDistributionService::class)->distribute($this->batch, $this->feed, $kg, $this->manager);
    }

    public function test_chaque_mouvement_diffuse_un_evenement(): void
    {
        Event::fake([StockMovementRecorded::class]);

        $this->distribute(50);

        Event::assertDispatched(StockMovementRecorded::class, fn ($e) => $e->movement->quantity === '-50.000');
    }

    public function test_le_franchissement_du_seuil_declenche_stock_critical_une_seule_fois(): void
    {
        Event::fake([StockCritical::class]);

        $this->distribute(250);   // 500 → 250 : au-dessus du seuil
        Event::assertNotDispatched(StockCritical::class);

        $this->distribute(60);    // 250 → 190 : franchissement
        Event::assertDispatched(StockCritical::class, fn ($e) => $e->quantity === '190.000');

        $this->distribute(40);    // 190 → 150 : déjà sous le seuil, pas de nouvelle alerte
        Event::assertDispatchedTimes(StockCritical::class, 1);
    }

    public function test_aucun_evenement_si_la_transaction_est_annulee(): void
    {
        Event::fake([StockMovementRecorded::class, StockCritical::class]);
        FeedDistribution::creating(fn () => throw new RuntimeException('Panne simulée'));

        try {
            $this->distribute(400);
        } catch (RuntimeException) {
        }

        Event::assertNotDispatched(StockMovementRecorded::class);
        Event::assertNotDispatched(StockCritical::class);
    }

    public function test_les_responsables_actifs_recoivent_la_notification(): void
    {
        Notification::fake();
        $technician = User::factory()->technician()->for($this->manager->farm)->create();
        $inactiveManager = User::factory()->manager()->inactive()->for($this->manager->farm)->create();
        $otherFarmManager = User::factory()->manager()->create();

        $this->distribute(320);   // 500 → 180

        Notification::assertSentTo($this->manager, CriticalStockNotification::class, function ($notification, array $channels) {
            return $channels === ['database', 'mail']
                && $notification->toArray($this->manager)['message'] === "Alerte : le stock de l'intrant NPK porc est inférieur au seuil minimum défini.";
        });
        Notification::assertNotSentTo([$technician, $inactiveManager, $otherFarmManager], CriticalStockNotification::class);
    }

    public function test_la_notification_est_consultable_par_lapi(): void
    {
        $this->distribute(320);

        $this->actingAs($this->manager, 'sanctum')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.type', 'stock_critical')
            ->assertJsonPath('data.0.data.quantity', '180.000');

        $this->postJson('/api/notifications/read-all')->assertNoContent();
        $this->getJson('/api/notifications?unread=1')->assertJsonCount(0, 'data');
    }
}
