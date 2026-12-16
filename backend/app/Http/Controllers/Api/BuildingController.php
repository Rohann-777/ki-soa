<?php

namespace App\Http\Controllers\Api;

use App\Enums\BatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Building\StoreBuildingRequest;
use App\Http\Requests\Building\UpdateBuildingRequest;
use App\Http\Resources\BuildingResource;
use App\Models\Building;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Bâtiments (unités de production) de l'exploitation de l'utilisateur.
 * Toutes les requêtes Building passent par le scope FarmScope.
 */
class BuildingController extends Controller
{
    /** GET /api/buildings?search=&type=&state= */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Building::class);

        $buildings = Building::query()
            ->withCount(['batches as active_batches_count' => fn ($q) => $q->where('status', BatchStatus::Active)])
            ->when($request->string('search')->trim()->value(), function ($query, string $search) {
                $query->where(fn ($q) => $q->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            })
            ->when($request->query('type'), fn ($query, $type) => $query->where('type', $type))
            ->when($request->query('state'), fn ($query, $state) => $query->where('state', $state))
            ->orderBy('code')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100))
            ->withQueryString();

        return BuildingResource::collection($buildings);
    }

    /** POST /api/buildings */
    public function store(StoreBuildingRequest $request): JsonResponse
    {
        // farm_id est ajouté automatiquement par le trait BelongsToFarm.
        $building = Building::create($request->validated());

        return (new BuildingResource($building->refresh()))
            ->response()
            ->setStatusCode(201);
    }

    /** GET /api/buildings/{building} */
    public function show(Building $building): BuildingResource
    {
        Gate::authorize('view', $building);

        return new BuildingResource($building->loadCount([
            'batches as active_batches_count' => fn ($q) => $q->where('status', BatchStatus::Active),
        ]));
    }

    /** PUT|PATCH /api/buildings/{building} */
    public function update(UpdateBuildingRequest $request, Building $building): BuildingResource
    {
        $building->update($request->validated());

        return new BuildingResource($building);
    }

    /** DELETE /api/buildings/{building} */
    public function destroy(Building $building): Response|JsonResponse
    {
        Gate::authorize('delete', $building);

        // Un bâtiment qui a hébergé des lots fait partie de l'historique :
        // on le met hors service au lieu de le supprimer.
        if ($building->batches()->exists()) {
            return response()->json([
                'message' => 'Ce bâtiment a hébergé des lots : passez-le hors service plutôt que de le supprimer.',
            ], 409);
        }

        $building->delete();

        return response()->noContent();
    }
}
