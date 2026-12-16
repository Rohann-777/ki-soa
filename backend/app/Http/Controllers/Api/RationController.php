<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ration\RationRequest;
use App\Http\Resources\RationResource;
use App\Models\Batch;
use App\Models\Ration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Plan d'alimentation d'un lot (routes imbriquées "shallow").
 */
class RationController extends Controller
{
    /** GET /api/batches/{batch}/rations */
    public function index(Batch $batch): AnonymousResourceCollection
    {
        Gate::authorize('view', $batch);

        $rations = $batch->rations()->with(['input:id,name', 'batch'])->orderBy('starts_on')->get();

        return RationResource::collection($rations);
    }

    /** POST /api/batches/{batch}/rations */
    public function store(RationRequest $request, Batch $batch): JsonResponse
    {
        // batch_id vient de l'URL, farm_id de l'utilisateur (trait BelongsToFarm).
        $ration = $batch->rations()->create($request->validated());

        return (new RationResource($ration->load(['input', 'batch'])))->response()->setStatusCode(201);
    }

    /** PUT|PATCH /api/rations/{ration} */
    public function update(RationRequest $request, Ration $ration): RationResource
    {
        $ration->update($request->validated());

        return new RationResource($ration->load(['input', 'batch']));
    }

    /** DELETE /api/rations/{ration} */
    public function destroy(Ration $ration): Response
    {
        Gate::authorize('delete', $ration);

        $ration->delete();

        return response()->noContent();
    }
}
