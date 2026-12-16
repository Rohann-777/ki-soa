<?php

namespace App\Http\Controllers\Api;

use App\Enums\InputCategory;
use App\Http\Controllers\Controller;
use App\Http\Resources\StockForecastResource;
use App\Jobs\ComputeStockForecast;
use App\Models\Input;
use App\Models\StockForecast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Module personnel : prévisions de rupture des aliments de l'exploitation.
 * Les prévisions sont calculées en arrière-plan ; cette API les lit.
 */
class StockForecastController extends Controller
{
    /** GET /api/forecasts : les plus urgentes d'abord */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Input::class);

        $forecasts = StockForecast::query()
            ->with('input')
            ->orderByRaw('order_deadline_on IS NULL')   // sans consommation : en dernier
            ->orderBy('order_deadline_on')
            ->get();

        return StockForecastResource::collection($forecasts);
    }

    /** POST /api/forecasts/refresh : relance les calculs (202, traitement différé) */
    public function refresh(Request $request): JsonResponse
    {
        Gate::authorize('create', Input::class);   // responsable

        $ids = Input::query()->where('category', InputCategory::Feed)->where('is_active', true)->pluck('id');
        $ids->each(fn (int $id) => ComputeStockForecast::dispatch($id));

        return response()->json([
            'message' => "Recalcul demandé pour {$ids->count()} aliment(s).",
        ], 202);
    }
}
