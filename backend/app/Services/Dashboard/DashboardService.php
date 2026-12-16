<?php

namespace App\Services\Dashboard;

use App\Enums\BatchOutputType;
use App\Enums\BatchStatus;
use App\Enums\BuildingState;
use App\Models\Activity;
use App\Models\Batch;
use App\Models\BatchOutput;
use App\Models\Building;
use App\Models\FeedDistribution;
use App\Models\Input;
use App\Models\Ration;
use App\Models\StockForecast;
use App\Services\Batches\BatchPerformanceService;
use App\Services\Finance\FinanceService;
use App\Support\Decimal;
use Illuminate\Support\Carbon;

/**
 * Tableau de bord d'une exploitation (section 14).
 *
 * Les requêtes précisent farm_id explicitement : les résultats sont mis en
 * cache par exploitation et ne doivent dépendre que de l'exploitation.
 */
final class DashboardService
{
    public function __construct(
        private readonly FinanceService $finance,
        private readonly BatchPerformanceService $performance,
    ) {}

    /** Partie technique : visible par tout le personnel. */
    public function technical(int $farmId): array
    {
        $today = Carbon::today();

        $activeBatches = Batch::withoutGlobalScopes()->where('farm_id', $farmId)->where('status', BatchStatus::Active)->get();
        $buildings = Building::withoutGlobalScopes()->where('farm_id', $farmId)->get(['id', 'state', 'capacity']);
        $operational = $buildings->where('state', BuildingState::Operational);
        $animals = (int) $activeBatches->sum('current_headcount');
        $capacity = (int) $operational->sum('capacity');

        $inputs = Input::withoutGlobalScopes()->where('farm_id', $farmId)->where('is_active', true)->orderBy('name')->get();
        $stockValue = $inputs->reduce(fn (string $sum, Input $i) => bcadd($sum, bcmul($i->quantity_available, $i->unit_price, 5), 5), '0');

        $forecasts = StockForecast::withoutGlobalScopes()->where('farm_id', $farmId)->with('input:id,name,unit')->get();
        $nextStockout = $forecasts->whereNotNull('stockout_on')->sortBy('stockout_on')->first();

        return [
            'generated_at' => now()->toIso8601String(),
            'batches' => [
                'active' => $activeBatches->count(),
                'planned' => Batch::withoutGlobalScopes()->where('farm_id', $farmId)->where('status', BatchStatus::Planned)->count(),
                'animals' => $animals,
            ],
            'production_units' => [
                'total' => $buildings->count(),
                'operational' => $operational->count(),
                'capacity' => $capacity,
            ],
            'stocks' => [
                'value' => Decimal::normalize($stockValue, 2),
                'items' => $inputs->map(fn (Input $i) => [
                    'id' => $i->id,
                    'name' => $i->name,
                    'category' => $i->category->label(),
                    'unit' => $i->unit,
                    'quantity_available' => $i->quantity_available,
                    'alert_threshold' => $i->alert_threshold,
                    'is_critical' => $i->isCritical(),
                ])->values(),
            ],
            'alerts' => [
                'critical_stocks' => $inputs->filter->isCritical()->map(fn (Input $i) => [
                    'input_id' => $i->id, 'name' => $i->name, 'quantity' => $i->quantity_available, 'unit' => $i->unit,
                ])->values(),
                'orders_to_place' => $forecasts
                    ->filter(fn (StockForecast $f) => in_array($f->status(), ['order_now', 'order_soon'], true))
                    ->sortBy('order_deadline_on')
                    ->map(fn (StockForecast $f) => [
                        'input_id' => $f->input_id,
                        'name' => $f->input->name,
                        'status' => $f->status(),
                        'order_deadline_on' => $f->order_deadline_on->toDateString(),
                        'suggested_order_quantity' => $f->suggested_order_quantity,
                        'unit' => $f->input->unit,
                    ])->values(),
            ],
            'next_stockout' => $nextStockout ? [
                'input' => $nextStockout->input->name,
                'stockout_on' => $nextStockout->stockout_on->toDateString(),
                'days_remaining' => $nextStockout->days_remaining,
            ] : null,
            'recent_activities' => Activity::withoutGlobalScopes()
                ->where('farm_id', $farmId)
                ->with(['batch' => fn ($q) => $q->withoutGlobalScopes()->select('id', 'code'), 'user:id,name'])
                ->orderByDesc('performed_at')->orderByDesc('id')
                ->limit(5)->get()
                ->map(fn (Activity $a) => [
                    'id' => $a->id,
                    'type' => $a->type->label(),
                    'performed_at' => $a->performed_at->toIso8601String(),
                    'batch' => $a->batch->code,
                    'user' => $a->user->name,
                    'description' => $a->description,
                ]),
            'indicators' => [
                // Indicateurs calculés supplémentaires (section 14).
                'occupancy_rate' => $capacity > 0 ? $this->percent($animals, $capacity) : null,
                'mortality_rate_active_batches' => $this->mortalityRate($activeBatches),
                'ration_compliance_7d' => $this->rationCompliance($farmId, $activeBatches, $today),
                'avg_feed_conversion_ratio' => $this->averageFeedConversion(),
            ],
        ];
    }

    /** Partie financière : réservée au responsable (Gate view-finances). */
    public function finance(int $farmId): array
    {
        $today = Carbon::today();
        $month = $this->finance->summary($farmId, $today->copy()->startOfMonth(), $today);
        $year = $this->finance->summary($farmId, $today->copy()->startOfYear(), $today);

        // Série des 6 derniers mois (graphique recettes / dépenses / marge).
        $series = collect(range(5, 0))->map(function (int $monthsAgo) use ($farmId, $today) {
            $start = $today->copy()->startOfMonth()->subMonths($monthsAgo);
            $summary = $this->finance->summary($farmId, $start, $start->copy()->endOfMonth());

            return [
                'month' => $start->format('Y-m'),
                'expenses' => $summary['expenses']['total'],
                'revenues' => $summary['revenues']['total'],
                'margin' => $summary['margin'],
            ];
        });

        return [
            'month_to_date' => [
                'expenses' => $month['expenses']['total'],
                'revenues' => $month['revenues']['total'],
                'margin' => $month['margin'],
            ],
            'year_to_date' => [
                'expenses' => $year['expenses']['total'],
                'revenues' => $year['revenues']['total'],
                'margin' => $year['margin'],
                'margin_rate' => $year['margin_rate'],
            ],
            'monthly' => $series,
        ];
    }

    /** Mortalités des lots en cours / effectif initial de ces lots, en %. */
    private function mortalityRate($activeBatches): ?string
    {
        $initial = (int) $activeBatches->sum('initial_headcount');

        if ($initial === 0) {
            return null;
        }

        $deaths = (int) BatchOutput::withoutGlobalScopes()
            ->whereIn('batch_id', $activeBatches->pluck('id'))
            ->where('type', BatchOutputType::Mortality)
            ->sum('head_count');

        return $this->percent($deaths, $initial);
    }

    /**
     * Respect du plan d'alimentation : aliment réellement distribué sur
     * 7 jours / besoin théorique (rations en vigueur × effectifs × 7), en %.
     * Proche de 100 % : les rations sont suivies ; très en dessous : sous-
     * alimentation ou oubli de saisie ; très au-dessus : gaspillage.
     */
    private function rationCompliance(int $farmId, $activeBatches, Carbon $today): ?string
    {
        $daily = Ration::withoutGlobalScopes()
            ->whereIn('batch_id', $activeBatches->pluck('id'))
            ->inEffectOn($today)
            ->get()
            ->reduce(function (string $sum, Ration $r) use ($activeBatches) {
                $heads = (string) $activeBatches->firstWhere('id', $r->batch_id)->current_headcount;

                return bcadd($sum, bcmul($r->kg_per_head_per_day, $heads, 3), 3);
            }, '0.000');

        if (bccomp($daily, '0', 3) === 0) {
            return null;
        }

        $distributed = Decimal::normalize(FeedDistribution::withoutGlobalScopes()
            ->where('farm_id', $farmId)
            ->where('distributed_at', '>=', $today->copy()->subDays(6))
            ->sum('quantity_kg'));

        return Decimal::normalize(bcmul(bcdiv($distributed, bcmul($daily, '7', 3), 6), '100', 4), 1);
    }

    /** IC moyen des lots terminés (via le service de résultats de campagne). */
    private function averageFeedConversion(): ?string
    {
        $ratios = $this->performance->ranking(BatchStatus::Completed, 50)
            ->pluck('technical.feed_conversion_ratio')
            ->filter();

        return $ratios->isEmpty()
            ? null
            : Decimal::normalize(bcdiv($ratios->reduce(fn ($s, $r) => bcadd($s, $r, 4), '0'), (string) $ratios->count(), 4), 2);
    }

    private function percent(int $part, int $whole): string
    {
        return Decimal::normalize(bcdiv((string) ($part * 100), (string) $whole, 4), 1);
    }
}
