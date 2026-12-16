<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ValidatesPeriodFilters;
use App\Http\Controllers\Controller;
use App\Http\Requests\Activity\ActivityRequest;
use App\Http\Resources\ActivityResource;
use App\Models\Activity;
use App\Models\Batch;
use App\Services\Batches\ActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Activités techniques : fonctionnalité qui illustre la section 15
 * (recherche, filtres, tri, pagination).
 */
class ActivityController extends Controller
{
    use ValidatesPeriodFilters;

    /** Tris autorisés : liste blanche, jamais un nom de colonne libre. */
    private const SORTS = [
        'performed_at' => ['performed_at', 'asc'],
        '-performed_at' => ['performed_at', 'desc'],
        'cost' => ['cost', 'asc'],
        '-cost' => ['cost', 'desc'],
        'type' => ['type', 'asc'],
        '-type' => ['type', 'desc'],
    ];

    public function __construct(private readonly ActivityService $activities) {}

    /**
     * GET /api/activities
     *   ?batch_id=      campagne (lot)
     *   &building_id=   unité de production
     *   &from=&to=      période (dates incluses)
     *   &type=          type d'activité
     *   &user_id=       utilisateur
     *   &search=        texte dans la description ou le code du lot
     *   &sort=-performed_at|performed_at|-cost|cost|type
     *   &per_page=15    (1 à 100)
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Activity::class);
        $this->validatePeriod($request);

        [$column, $direction] = self::SORTS[$request->query('sort')] ?? self::SORTS['-performed_at'];

        $activities = Activity::query()
            ->with(['batch:id,code,building_id', 'batch.building:id,code', 'user:id,name', 'expense:id,activity_id'])
            ->when($request->integer('batch_id'), fn ($q, $id) => $q->where('batch_id', $id))
            ->when($request->integer('building_id'), fn ($q, $id) => $q->whereHas('batch', fn ($b) => $b->where('building_id', $id)))
            ->when($request->date('from'), fn ($q, $from) => $q->where('performed_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn ($q, $to) => $q->where('performed_at', '<=', $to->endOfDay()))
            ->when($request->query('type'), fn ($q, $type) => $q->where('type', $type))
            ->when($request->integer('user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->when($request->string('search')->trim()->value(), function ($q, $search) {
                $q->where(fn ($q) => $q
                    ->where('description', 'like', "%{$search}%")
                    ->orWhereHas('batch', fn ($b) => $b->where('code', 'like', "%{$search}%")));
            })
            ->orderBy($column, $direction)
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100))
            ->withQueryString();

        return ActivityResource::collection($activities);
    }

    /** POST /api/activities */
    public function store(ActivityRequest $request): JsonResponse
    {
        $batch = Batch::findOrFail($request->validated('batch_id'));

        $activity = $this->activities->create($batch, $request->validated(), $request->user());

        return (new ActivityResource($activity->load(['batch.building', 'user', 'expense'])))
            ->response()
            ->setStatusCode(201);
    }

    /** GET /api/activities/{activity} */
    public function show(Activity $activity): ActivityResource
    {
        Gate::authorize('view', $activity);

        return new ActivityResource($activity->load(['batch.building', 'user', 'expense']));
    }

    /** PUT|PATCH /api/activities/{activity} */
    public function update(ActivityRequest $request, Activity $activity): ActivityResource
    {
        $activity = $this->activities->update($activity, $request->validated(), $request->user());

        return new ActivityResource($activity->load(['batch.building', 'user', 'expense']));
    }

    /** DELETE /api/activities/{activity} */
    public function destroy(Activity $activity): Response
    {
        Gate::authorize('delete', $activity);

        $this->activities->delete($activity);

        return response()->noContent();
    }
}
