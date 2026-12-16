<?php

namespace App\Http\Controllers\Api;

use App\Enums\BatchStatus;
use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Services\Batches\BatchPerformanceService;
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
    public function __construct(private readonly BatchPerformanceService $performance) {}

    /** GET /api/batches/performance?status=completed&limit=10 : classement */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('view-finances');

        $data = $request->validate([
            'status' => ['nullable', Rule::in([BatchStatus::Completed->value, BatchStatus::Active->value])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $ranking = $this->performance->ranking(
            BatchStatus::from($data['status'] ?? BatchStatus::Completed->value),
            (int) ($data['limit'] ?? 10),
        );

        return response()->json(['data' => $ranking]);
    }

    /** GET /api/batches/{batch}/performance */
    public function show(Batch $batch): JsonResponse
    {
        Gate::authorize('view-finances');

        return response()->json(['data' => $this->performance->forBatch($batch)]);
    }
}
