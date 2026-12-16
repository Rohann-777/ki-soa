<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ValidatesPeriodFilters;
use App\Http\Controllers\Controller;
use App\Http\Requests\Feeding\StoreFeedDistributionRequest;
use App\Http\Resources\FeedDistributionResource;
use App\Models\Batch;
use App\Models\FeedDistribution;
use App\Models\Input;
use App\Services\Feeding\FeedDistributionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class FeedDistributionController extends Controller
{
    use ValidatesPeriodFilters;

    /** Tris autorisés (liste blanche : jamais de nom de colonne venant du client). */
    private const SORTS = [
        'distributed_at' => ['distributed_at', 'asc'],
        '-distributed_at' => ['distributed_at', 'desc'],
        'quantity_kg' => ['quantity_kg', 'asc'],
        '-quantity_kg' => ['quantity_kg', 'desc'],
    ];

    /**
     * GET /api/feed-distributions
     *   ?batch_id=&input_id=&user_id=&from=2026-12-01&to=2026-12-15
     *   &search=LOT-2026&sort=-quantity_kg&per_page=20
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', FeedDistribution::class);
        $this->validatePeriod($request);

        [$column, $direction] = self::SORTS[$request->query('sort')] ?? self::SORTS['-distributed_at'];

        $distributions = FeedDistribution::query()
            ->with(['batch:id,code', 'input:id,name', 'user:id,name'])
            ->when($request->integer('batch_id'), fn ($q, $id) => $q->where('batch_id', $id))
            ->when($request->integer('input_id'), fn ($q, $id) => $q->where('input_id', $id))
            ->when($request->integer('user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->when($request->date('from'), fn ($q, $from) => $q->where('distributed_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn ($q, $to) => $q->where('distributed_at', '<=', $to->endOfDay()))
            ->when($request->string('search')->trim()->value(), function ($q, $search) {
                $q->where(fn ($q) => $q
                    ->whereHas('batch', fn ($b) => $b->where('code', 'like', "%{$search}%"))
                    ->orWhereHas('input', fn ($i) => $i->where('name', 'like', "%{$search}%"))
                    ->orWhere('notes', 'like', "%{$search}%"));
            })
            ->orderBy($column, $direction)
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100))
            ->withQueryString();

        return FeedDistributionResource::collection($distributions);
    }

    /** POST /api/feed-distributions */
    public function store(StoreFeedDistributionRequest $request, FeedDistributionService $service): JsonResponse
    {
        $data = $request->validated();

        // Les deux recherches passent par le scope d'exploitation.
        $batch = Batch::findOrFail($data['batch_id']);
        $input = Input::findOrFail($data['input_id']);

        $distribution = $service->distribute(
            $batch,
            $input,
            $data['quantity_kg'],
            $request->user(),
            $request->date('distributed_at'),
            $data['notes'] ?? null,
        );

        return (new FeedDistributionResource($distribution->load(['batch', 'input', 'user', 'stockMovement'])))
            ->response()
            ->setStatusCode(201);
    }

    /** GET /api/feed-distributions/{feed_distribution} */
    public function show(FeedDistribution $feedDistribution): FeedDistributionResource
    {
        Gate::authorize('view', $feedDistribution);

        return new FeedDistributionResource($feedDistribution->load(['batch', 'input', 'user', 'stockMovement']));
    }
}
