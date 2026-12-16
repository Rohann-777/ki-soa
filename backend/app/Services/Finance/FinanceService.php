<?php

namespace App\Services\Finance;

use App\Enums\ExpenseCategory;
use App\Enums\RevenueCategory;
use App\Models\Expense;
use App\Models\Revenue;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gestion financière simplifiée (section 13) :
 *
 *     Marge simplifiée = Recettes − Dépenses
 *
 * L'exploitation est passée explicitement : le service fonctionne aussi
 * hors requête HTTP (job, cache, commande), où le scope d'isolation
 * ne s'applique pas.
 */
final class FinanceService
{
    public function summary(int $farmId, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $expenses = $this->totalsByCategory(Expense::query(), 'spent_on', $farmId, $from, $to);
        $revenues = $this->totalsByCategory(Revenue::query(), 'received_on', $farmId, $from, $to);

        $totalExpenses = $this->sum($expenses);
        $totalRevenues = $this->sum($revenues);
        $margin = bcsub($totalRevenues, $totalExpenses, 2);

        return [
            'period' => ['from' => $from?->toDateString(), 'to' => $to?->toDateString()],
            'expenses' => [
                'total' => $totalExpenses,
                'by_category' => $this->describe($expenses, ExpenseCategory::class),
            ],
            'revenues' => [
                'total' => $totalRevenues,
                'by_category' => $this->describe($revenues, RevenueCategory::class),
            ],
            'margin' => $margin,
            // Part de la marge dans les recettes, en %.
            'margin_rate' => bccomp($totalRevenues, '0', 2) > 0
                ? Decimal::normalize(bcmul(bcdiv($margin, $totalRevenues, 6), '100', 6), 1)
                : null,
        ];
    }

    /** @return array<string, string> catégorie => total */
    private function totalsByCategory(Builder $query, string $dateColumn, int $farmId, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        return $query
            ->withoutGlobalScopes()
            ->where('farm_id', $farmId)
            ->when($from, fn ($q) => $q->whereDate($dateColumn, '>=', $from))
            ->when($to, fn ($q) => $q->whereDate($dateColumn, '<=', $to))
            ->selectRaw('category, SUM(amount) AS total')
            ->groupBy('category')
            ->toBase()
            ->pluck('total', 'category')
            ->map(fn ($total) => Decimal::normalize($total, 2))
            ->all();
    }

    private function sum(array $totals): string
    {
        return array_reduce($totals, fn (string $carry, string $total) => bcadd($carry, $total, 2), '0.00');
    }

    /** @param class-string<ExpenseCategory|RevenueCategory> $enum */
    private function describe(array $totals, string $enum): array
    {
        arsort($totals, SORT_NUMERIC);

        return collect($totals)
            ->map(fn (string $total, string $category) => [
                'value' => $category,
                'label' => $enum::from($category)->label(),
                'total' => $total,
            ])
            ->values()
            ->all();
    }
}
