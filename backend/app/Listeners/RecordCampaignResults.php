<?php

namespace App\Listeners;

use App\Events\CampaignCompleted;
use App\Services\Batches\BatchPerformanceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * À la clôture d'un lot, calcule ses résultats définitifs et les consigne
 * dans le journal de l'application (traçabilité du bilan de campagne).
 */
class RecordCampaignResults implements ShouldQueue
{
    public function __construct(private readonly BatchPerformanceService $performance) {}

    public function handle(CampaignCompleted $event): void
    {
        $results = $this->performance->forBatch($event->batch);

        Log::info("Campagne {$event->batch->code} clôturée", [
            'batch_id' => $event->batch->id,
            'farm_id' => $event->batch->farm_id,
            'duration_days' => $results['batch']['duration_days'],
            'mortality_rate' => $results['technical']['mortality_rate'],
            'feed_conversion_ratio' => $results['technical']['feed_conversion_ratio'],
            'margin' => $results['economics']['margin'],
        ]);
    }
}
