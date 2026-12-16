<?php

namespace App\Http\Controllers\Api;

use App\Enums\BatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Batch\StoreBatchRequest;
use App\Http\Requests\Batch\UpdateBatchRequest;
use App\Http\Resources\BatchResource;
use App\Models\Batch;
use App\Services\Batches\BatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Lots (bandes) = campagnes de l'élevage porcin.
 */
class BatchController extends Controller
{
    private const SORTS = [
        'started_on' => ['started_on', 'asc'],
        '-started_on' => ['started_on', 'desc'],
        'code' => ['code', 'asc'],
        '-code' => ['code', 'desc'],
    ];

    public function __construct(private readonly BatchService $batches) {}

    /** GET /api/batches?status=&building_id=&production_id=&search=&sort= */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Batch::class);

        [$column, $direction] = self::SORTS[$request->query('sort')] ?? self::SORTS['-started_on'];

        $batches = Batch::query()
            ->with(['building:id,code,name', 'production:id,name,unit'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->integer('building_id'), fn ($q, $id) => $q->where('building_id', $id))
            ->when($request->integer('production_id'), fn ($q, $id) => $q->where('production_id', $id))
            ->when($request->string('search')->trim()->value(), fn ($q, $search) => $q->where('code', 'like', "%{$search}%"))
            ->orderBy($column, $direction)
            ->paginate(min(max($request->integer('per_page', 15), 1), 100))
            ->withQueryString();

        return BatchResource::collection($batches);
    }

    /** POST /api/batches */
    public function store(StoreBatchRequest $request): JsonResponse
    {
        $batch = $this->batches->create($request->validated(), $request->user());

        return (new BatchResource($batch->load(['building', 'production'])))->response()->setStatusCode(201);
    }

    /** GET /api/batches/{batch} */
    public function show(Batch $batch): BatchResource
    {
        Gate::authorize('view', $batch);

        return new BatchResource($batch->load(['building', 'production']));
    }

    /** PUT|PATCH /api/batches/{batch} */
    public function update(UpdateBatchRequest $request, Batch $batch): BatchResource
    {
        $batch->update($request->validated());

        return new BatchResource($batch->load(['building', 'production']));
    }

    /** POST /api/batches/{batch}/start */
    public function start(Batch $batch): BatchResource
    {
        Gate::authorize('changeStatus', $batch);

        return new BatchResource($this->batches->start($batch)->load(['building', 'production']));
    }

    /** POST /api/batches/{batch}/complete  { ended_on } */
    public function complete(Request $request, Batch $batch): BatchResource
    {
        Gate::authorize('changeStatus', $batch);

        $data = $request->validate(['ended_on' => ['nullable', 'date']]);

        $completed = $this->batches->complete($batch, isset($data['ended_on']) ? $request->date('ended_on') : today());

        return new BatchResource($completed->load(['building', 'production']));
    }

    /** POST /api/batches/{batch}/cancel */
    public function cancel(Batch $batch): BatchResource
    {
        Gate::authorize('changeStatus', $batch);

        return new BatchResource($this->batches->cancel($batch)->load(['building', 'production']));
    }

    /** DELETE /api/batches/{batch} : seulement un lot planifié sans aucun historique. */
    public function destroy(Batch $batch): Response|JsonResponse
    {
        Gate::authorize('delete', $batch);

        $hasHistory = $batch->status !== BatchStatus::Planned
            || $batch->feedDistributions()->exists()
            || $batch->activities()->exists()
            || $batch->outputs()->exists()
            || $batch->rations()->exists();

        if ($hasHistory) {
            return response()->json(['message' => 'Seul un lot planifié sans historique peut être supprimé : annulez-le ou clôturez-le.'], 409);
        }

        $batch->delete();

        return response()->noContent();
    }
}
