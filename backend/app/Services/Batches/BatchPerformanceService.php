<?php

namespace App\Services\Batches;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\StockMovement;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Résultats technico-économiques d'un lot (campagne).
 *
 * Coût du lot = coût alimentaire (consommations × prix scellé dans le journal)
 *             + dépenses directes rattachées au lot (activités, frais saisis)
 * Marge du lot = recettes du lot − coût du lot
 *
 * Remarque : la marge simplifiée de l'exploitation (FinanceService) compte
 * l'aliment à l'achat ; la marge d'un lot le compte à la consommation.
 * Les deux vues sont cohérentes : l'aliment acheté mais pas encore consommé
 * est en stock, il n'appartient encore à aucun lot.
 */
final class BatchPerformanceService
{
    /**
     * Lots enrichis de leurs agrégats, calculés par la base en une requête
     * (sous-requêtes SUM), sans charger les lignes de détail.
     */
    public function query(): Builder
    {
        return Batch::query()
            ->with(['building:id,code,name', 'production:id,name'])
            ->withSum('feedDistributions as feed_kg', 'quantity_kg')
            ->withSum('expenses as direct_expenses', 'amount')
            ->withSum('revenues as revenue_total', 'amount')
            ->withSum(['outputs as mortality_heads' => fn ($q) => $q->where('type', 'mortality')], 'head_count')
            ->withSum(['outputs as sold_heads' => fn ($q) => $q->where('type', 'sale')], 'head_count')
            ->withSum(['outputs as sold_weight_kg' => fn ($q) => $q->where('type', 'sale')], 'total_weight_kg')
            ->addSelect(['feed_cost' => StockMovement::query()
                ->selectRaw('COALESCE(SUM(-quantity * unit_price), 0)')
                ->whereColumn('stock_movements.batch_id', 'batches.id')
                ->where('type', 'consumption'),
            ]);
    }

    public function forBatch(Batch $batch): array
    {
        return $this->indicators($this->query()->whereKey($batch->getKey())->firstOrFail());
    }

    /**
     * Classement des lots par marge par animal vendu (les meilleurs d'abord).
     *
     * @return Collection<int, array>
     */
    public function ranking(BatchStatus $status = BatchStatus::Completed, int $limit = 10): Collection
    {
        return $this->query()
            ->where('status', $status)
            ->get()
            ->map(fn (Batch $batch) => $this->indicators($batch))
            ->sortByDesc(fn (array $row) => $row['economics']['margin_per_head_sold'] === null
                ? PHP_INT_MIN
                : (float) $row['economics']['margin_per_head_sold'])
            ->values()
            ->take($limit);
    }

    /**
     * Indicateurs calculés à partir des agrégats (bcmath : calculs exacts).
     */
    public function indicators(Batch $batch): array
    {
        $initial = (int) $batch->initial_headcount;
        $feedKg = Decimal::normalize($batch->feed_kg ?? 0);
        $feedCost = Decimal::normalize($batch->feed_cost ?? 0, 2);
        $directExpenses = Decimal::normalize($batch->direct_expenses ?? 0, 2);
        $totalCost = bcadd($feedCost, $directExpenses, 2);
        $revenue = Decimal::normalize($batch->revenue_total ?? 0, 2);
        $margin = bcsub($revenue, $totalCost, 2);
        $mortality = (int) $batch->mortality_heads;
        $sold = (int) $batch->sold_heads;
        $soldWeight = Decimal::normalize($batch->sold_weight_kg ?? 0);

        // Indice de consommation (IC) : kg d'aliment pour 1 kg de poids gagné.
        // Gain = poids vendu − poids d'entrée des animaux vendus. Significatif
        // surtout pour un lot terminé.
        $fcr = null;
        if ($sold > 0 && $batch->initial_avg_weight_kg !== null) {
            $gain = bcsub($soldWeight, bcmul((string) $sold, $batch->initial_avg_weight_kg, 3), 3);
            $fcr = bccomp($gain, '0', 3) > 0 ? Decimal::normalize(bcdiv($feedKg, $gain, 6), 2) : null;
        }

        return [
            'batch' => [
                'id' => $batch->id,
                'code' => $batch->code,
                'status' => $batch->status->value,
                'building' => $batch->building?->name,
                'production' => $batch->production?->name,
                'started_on' => $batch->started_on->toDateString(),
                'ended_on' => $batch->ended_on?->toDateString(),
                'duration_days' => (int) $batch->started_on->diffInDays($batch->ended_on ?? today()),
            ],
            'technical' => [
                'initial_headcount' => $initial,
                'current_headcount' => (int) $batch->current_headcount,
                'mortality_heads' => $mortality,
                'mortality_rate' => $initial > 0 ? Decimal::normalize(bcdiv((string) ($mortality * 100), (string) $initial, 4), 1) : null,
                'sold_heads' => $sold,
                'sold_weight_kg' => $soldWeight,
                'avg_sale_weight_kg' => $sold > 0 ? Decimal::normalize(bcdiv($soldWeight, (string) $sold, 4), 1) : null,
                'feed_kg' => $feedKg,
                'feed_per_head_kg' => $initial > 0 ? Decimal::normalize(bcdiv($feedKg, (string) $initial, 4), 1) : null,
                'feed_conversion_ratio' => $fcr,
            ],
            'economics' => [
                'feed_cost' => $feedCost,
                'direct_expenses' => $directExpenses,
                'total_cost' => $totalCost,
                'revenue' => $revenue,
                'margin' => $margin,
                'margin_per_head_sold' => $sold > 0 ? Decimal::normalize(bcdiv($margin, (string) $sold, 4), 2) : null,
            ],
        ];
    }
}
