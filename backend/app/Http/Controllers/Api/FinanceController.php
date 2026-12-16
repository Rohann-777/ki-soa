<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceService;
use App\Support\FarmStatsCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class FinanceController extends Controller
{
    /** GET /api/finance/summary?from=2026-01-01&to=2026-12-31 */
    public function summary(Request $request, FinanceService $finance, FarmStatsCache $cache): JsonResponse
    {
        Gate::authorize('view-finances');

        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $farmId = $request->user()->farm_id;
        $from = $request->date('from');
        $to = $request->date('to');

        // Mis en cache par exploitation et par période ; invalidé à chaque
        // dépense ou recette enregistrée (trait InvalidatesFarmStats).
        $summary = $cache->remember(
            $farmId,
            'finance:'.($from?->toDateString() ?? '*').':'.($to?->toDateString() ?? '*'),
            fn () => $finance->summary($farmId, $from, $to),
        );

        return response()->json(['data' => $summary]);
    }
}
