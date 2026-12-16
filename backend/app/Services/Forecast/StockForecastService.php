<?php

namespace App\Services\Forecast;

use App\Enums\BatchStatus;
use App\Enums\ForecastMethod;
use App\Models\FeedDistribution;
use App\Models\Input;
use App\Models\Ration;
use App\Models\StockForecast;
use App\Support\Decimal;
use Illuminate\Support\Carbon;

/**
 * MODULE PERSONNEL — Prévision de rupture d'aliment.
 *
 * Question métier : "Quand vais-je manquer de cet aliment, quand dois-je
 * commander au plus tard, et combien ?"
 *
 *  1. consommation journalière :
 *     - méthode "historique" : moyenne des distributions réelles sur les
 *       14 derniers jours (ou depuis la première distribution si plus récente),
 *       dès qu'on dispose d'au moins 3 jours d'historique ;
 *     - sinon méthode "théorique" : Σ (ration en vigueur × effectif) des lots en cours ;
 *  2. jours restants        = stock ÷ consommation journalière ;
 *  3. date de rupture       = aujourd'hui + jours restants ;
 *  4. date limite de commande = date de rupture − délai de réapprovisionnement ;
 *  5. quantité suggérée     = conso × (délai + couverture cible) − stock,
 *     arrondie au conditionnement supérieur (sacs de 50 kg…).
 */
final class StockForecastService
{
    public const HISTORY_WINDOW_DAYS = 14;

    public const MIN_HISTORY_DAYS = 3;

    public function compute(Input $input): StockForecast
    {
        $today = Carbon::today();
        $stock = Decimal::normalize($input->quantity_available);

        [$daily, $method] = $this->dailyConsumption($input, $today);

        $daysRemaining = null;
        $stockoutOn = null;
        $orderDeadlineOn = null;
        $suggested = '0.000';

        if (bccomp($daily, '0', 3) > 0) {
            $daysRemaining = Decimal::normalize(bcdiv($stock, $daily, 4), 1);
            $stockoutOn = $today->copy()->addDays((int) floor((float) $daysRemaining));
            $orderDeadlineOn = $stockoutOn->copy()->subDays($input->lead_time_days);

            $coverageDays = $input->lead_time_days + $input->farm->target_coverage_days;
            $needed = bcsub(bcmul($daily, (string) $coverageDays, 3), $stock, 3);
            $suggested = bccomp($needed, '0', 3) > 0
                ? $this->roundUpToPackage($needed, $input->package_size)
                : '0.000';
        }

        // Une seule prévision par intrant : la dernière calculée remplace la précédente.
        $forecast = StockForecast::withoutGlobalScopes()->where('input_id', $input->id)->first() ?? new StockForecast;
        // Clés affectées explicitement : elles ne sont pas "fillable".
        $forecast->input_id = $input->id;
        $forecast->farm_id = $input->farm_id;
        $forecast->fill([
            'avg_daily_consumption' => $daily,
            'method' => $method,
            'days_remaining' => $daysRemaining,
            'stockout_on' => $stockoutOn,
            'order_deadline_on' => $orderDeadlineOn,
            'suggested_order_quantity' => $suggested,
            'computed_at' => now(),
        ])->save();

        return $forecast;
    }

    /**
     * @return array{0: string, 1: ForecastMethod}
     */
    private function dailyConsumption(Input $input, Carbon $today): array
    {
        $firstDistribution = FeedDistribution::withoutGlobalScopes()
            ->where('input_id', $input->id)
            ->min('distributed_at');

        if ($firstDistribution !== null) {
            $windowStart = $today->copy()->subDays(self::HISTORY_WINDOW_DAYS - 1);
            $start = Carbon::parse($firstDistribution)->startOfDay()->max($windowStart);
            $days = (int) $start->diffInDays($today) + 1;

            if ($days >= self::MIN_HISTORY_DAYS) {
                $total = FeedDistribution::withoutGlobalScopes()
                    ->where('input_id', $input->id)
                    ->where('distributed_at', '>=', $start)
                    ->sum('quantity_kg');

                return [Decimal::normalize(bcdiv(Decimal::normalize($total), (string) $days, 6)), ForecastMethod::History];
            }
        }

        return [$this->theoreticalConsumption($input, $today), ForecastMethod::Theoretical];
    }

    /** Σ (kg par tête et par jour × effectif actuel) des rations en vigueur des lots en cours. */
    private function theoreticalConsumption(Input $input, Carbon $today): string
    {
        return Ration::withoutGlobalScopes()
            ->where('input_id', $input->id)
            ->inEffectOn($today)
            ->whereHas('batch', fn ($q) => $q->withoutGlobalScopes()->where('status', BatchStatus::Active))
            ->with(['batch' => fn ($q) => $q->withoutGlobalScopes()])
            ->get()
            ->reduce(
                fn (string $sum, Ration $ration) => bcadd($sum, bcmul($ration->kg_per_head_per_day, (string) $ration->batch->current_headcount, 3), 3),
                '0.000',
            );
    }

    /** Arrondit au multiple supérieur du conditionnement (ex. 137 kg → 150 kg en sacs de 50). */
    private function roundUpToPackage(string $quantity, ?string $packageSize): string
    {
        if ($packageSize === null || bccomp($packageSize, '0', 3) <= 0) {
            return Decimal::normalize($quantity);
        }

        $packages = bcdiv($quantity, $packageSize, 0);
        if (bccomp(bcmul($packages, $packageSize, 3), $quantity, 3) < 0) {
            $packages = bcadd($packages, '1', 0);
        }

        return Decimal::normalize(bcmul($packages, $packageSize, 3));
    }
}
