<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Batch\StoreBatchOutputRequest;
use App\Http\Resources\BatchOutputResource;
use App\Models\Batch;
use App\Models\BatchOutput;
use App\Services\Batches\BatchOutputService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Sorties d'animaux d'un lot (résultats de production).
 */
class BatchOutputController extends Controller
{
    public function __construct(private readonly BatchOutputService $outputs) {}

    /** GET /api/batches/{batch}/outputs */
    public function index(Batch $batch): AnonymousResourceCollection
    {
        Gate::authorize('view', $batch);

        return BatchOutputResource::collection(
            $batch->outputs()->with(['user:id,name', 'revenue'])->orderByDesc('occurred_on')->orderByDesc('id')->get()
        );
    }

    /** POST /api/batches/{batch}/outputs */
    public function store(StoreBatchOutputRequest $request, Batch $batch): JsonResponse
    {
        Gate::authorize('view', $batch);

        $output = $this->outputs->record($batch, $request->validated(), $request->user());

        return (new BatchOutputResource($output->load(['user', 'revenue'])))->response()->setStatusCode(201);
    }

    /** DELETE /api/outputs/{output} : annulation d'une saisie erronée */
    public function destroy(BatchOutput $output): Response
    {
        Gate::authorize('delete', $output);

        $this->outputs->cancel($output);

        return response()->noContent();
    }
}
