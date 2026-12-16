<?php

namespace Tests\Feature\Stock;

use App\Enums\BatchStatus;
use App\Events\CampaignCompleted;
use App\Jobs\VerifyStockLedgers;
use App\Listeners\RecordCampaignResults;
use App\Models\Batch;
use App\Models\Input;
use App\Models\User;
use App\Notifications\LedgerTamperedNotification;
use App\Services\Batches\BatchService;
use App\Services\Stock\LedgerVerifier;
use App\Services\Stock\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ScheduledLedgerVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_controle_nocturne_alerte_les_responsables_de_lexploitation_touchee(): void
    {
        Notification::fake();

        $victim = User::factory()->manager()->create();
        $other = User::factory()->manager()->create();

        foreach ([$victim, $other] as $manager) {
            $input = Input::factory()->for($manager->farm)->create(['name' => "Aliment {$manager->id}"]);
            app(StockService::class)->receive($input, 500, 2600, $manager);
        }

        // Falsification directe en base sur l'exploitation de $victim.
        DB::table('stock_movements')->where('farm_id', $victim->farm_id)->update(['quantity' => '5000.000', 'stock_after' => '5000.000']);

        (new VerifyStockLedgers)->handle(app(LedgerVerifier::class));

        Notification::assertSentTo($victim, LedgerTamperedNotification::class,
            fn ($n) => $n->inputs[0]['input_name'] === "Aliment {$victim->id}");
        Notification::assertNotSentTo($other, LedgerTamperedNotification::class);
    }

    public function test_aucune_alerte_si_les_journaux_sont_integres(): void
    {
        Notification::fake();
        $manager = User::factory()->manager()->create();
        app(StockService::class)->receive(Input::factory()->for($manager->farm)->create(), 100, 2600, $manager);

        (new VerifyStockLedgers)->handle(app(LedgerVerifier::class));

        Notification::assertNothingSent();
    }

    public function test_la_cloture_dun_lot_diffuse_campaign_completed(): void
    {
        Event::fake([CampaignCompleted::class]);
        $batch = Batch::factory()->create(['status' => BatchStatus::Active, 'started_on' => now()->subMonth()]);
        $batch->forceFill(['current_headcount' => 0])->save();

        app(BatchService::class)->complete($batch, today());

        Event::assertDispatched(CampaignCompleted::class, fn ($e) => $e->batch->is($batch));
        Event::assertListening(CampaignCompleted::class, RecordCampaignResults::class);
    }
}
