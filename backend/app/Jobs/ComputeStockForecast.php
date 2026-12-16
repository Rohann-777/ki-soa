<?php

namespace App\Jobs;

use App\Enums\InputCategory;
use App\Models\Input;
use App\Services\Forecast\StockForecastService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Recalcule la prévision de rupture d'un aliment, en arrière-plan.
 *
 * ShouldBeUnique : tant qu'un calcul est déjà en attente pour cet aliment,
 * les demandes suivantes sont ignorées (anti-rafale). Dix distributions en
 * une minute ne produisent qu'un calcul, fait sur l'état le plus récent.
 */
class ComputeStockForecast implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Durée maximale du verrou d'unicité (secondes). */
    public int $uniqueFor = 120;

    public int $tries = 3;

    public function __construct(public int $inputId) {}

    public function uniqueId(): string
    {
        return (string) $this->inputId;
    }

    public function handle(StockForecastService $forecasts): void
    {
        // Pas d'utilisateur connecté dans un worker : on lit sans scope, par identifiant.
        $input = Input::withoutGlobalScopes()->with('farm')->find($this->inputId);

        if ($input === null || $input->category !== InputCategory::Feed) {
            return;
        }

        $forecast = $forecasts->compute($input);

        Log::info('Prévision de rupture recalculée', [
            'input_id' => $input->id,
            'method' => $forecast->method->value,
            'avg_daily_consumption' => $forecast->avg_daily_consumption,
            'stockout_on' => $forecast->stockout_on?->toDateString(),
        ]);
    }
}
