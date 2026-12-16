<?php

namespace App\Listeners;

use App\Enums\InputCategory;
use App\Events\StockMovementRecorded;
use App\Jobs\ComputeStockForecast;

/**
 * Après chaque mouvement d'un aliment, demande le recalcul de sa prévision
 * de rupture. Le listener est synchrone mais léger : il ne fait que placer
 * un Job dans la file d'attente.
 */
class QueueForecastRefresh
{
    public function handle(StockMovementRecorded $event): void
    {
        if (! config('kisoa.forecast.refresh_on_movement')) {
            return;
        }

        if ($event->movement->input?->category === InputCategory::Feed) {
            ComputeStockForecast::dispatch($event->movement->input_id);
        }
    }
}
