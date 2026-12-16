<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Production\ProductionRequest;
use App\Http\Resources\ProductionResource;
use App\Models\Production;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Référentiel des productions (porc charcutier, porcelet sevré…).
 * Liste courte : pas de pagination.
 */
class ProductionController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Production::class);

        return ProductionResource::collection(Production::withCount('batches')->orderBy('name')->get());
    }

    public function store(ProductionRequest $request): JsonResponse
    {
        $production = Production::create($request->validated());

        return (new ProductionResource($production))->response()->setStatusCode(201);
    }

    public function show(Production $production): ProductionResource
    {
        Gate::authorize('view', $production);

        return new ProductionResource($production->loadCount('batches'));
    }

    public function update(ProductionRequest $request, Production $production): ProductionResource
    {
        $production->update($request->validated());

        return new ProductionResource($production);
    }

    public function destroy(Production $production): Response|JsonResponse
    {
        Gate::authorize('delete', $production);

        if ($production->batches()->exists()) {
            return response()->json(['message' => 'Cette production est utilisée par des lots : elle ne peut pas être supprimée.'], 409);
        }

        $production->delete();

        return response()->noContent();
    }
}
