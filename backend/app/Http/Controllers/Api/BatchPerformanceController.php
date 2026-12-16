<?php

namespace App\Http\Controllers\Api;

use App\Enums\BatchStatus;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Services\Batches\BatchPerformanceService;
use App\Support\FarmStatsCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Résultats des campagnes : contiennent des montants, donc réservés
 * au responsable (Gate "view-finances").
 */
class BatchPerformanceController extends Controller
{
    public function __construct(
        private readonly BatchPerformanceService $performance,
        private readonly FarmStatsCache $cache,
    ) {}

    /** GET /api/batches/performance?status=completed&limit=10 : classement */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('view-finances');

        $data = $request->validate([
            'status' => ['nullable', Rule::in([BatchStatus::Completed->value, BatchStatus::Active->value])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $status = BatchStatus::from($data['status'] ?? BatchStatus::Completed->value);
        $limit = (int) ($data['limit'] ?? 10);

        $ranking = $this->cache->remember(
            $request->user()->farm_id,
            "performance:ranking:{$status->value}:{$limit}",
            fn () => $this->performance->ranking($status, $limit)->all(),
        );

        return response()->json(['data' => $ranking]);
    }

    /** GET /api/batches/{batch}/performance */
    public function show(Batch $batch): JsonResponse
    {
        Gate::authorize('view-finances');

        $results = $this->cache->remember(
            $batch->farm_id,
            "performance:batch:{$batch->id}",
            fn () => $this->performance->forBatch($batch),
        );

        return response()->json(['data' => $results]);
    }
}
