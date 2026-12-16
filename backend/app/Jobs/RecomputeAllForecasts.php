<?php

namespace App\Jobs;

use App\Enums\InputCategory;
use App\Models\Input;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Tâche planifiée chaque matin : même sans mouvement, le temps qui passe
 * rapproche la rupture. Lance un calcul par aliment actif, toutes
 * exploitations confondues.
 */
class RecomputeAllForecasts implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $count = 0;

        Input::withoutGlobalScopes()
            ->where('category', InputCategory::Feed)
            ->where('is_active', true)
            ->select('id')
            ->chunkById(200, function ($inputs) use (&$count) {
                foreach ($inputs as $input) {
                    ComputeStockForecast::dispatch($input->id);
                    $count++;
                }
            });

        Log::info('Recalcul planifié des prévisions de rupture', ['inputs' => $count]);
    }
}
