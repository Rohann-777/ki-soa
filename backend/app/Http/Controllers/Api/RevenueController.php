<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ValidatesPeriodFilters;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\RevenueRequest;
use App\Http\Resources\RevenueResource;
use App\Models\Revenue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class RevenueController extends Controller
{
    use ValidatesPeriodFilters;

    private const SORTS = [
        'received_on' => ['received_on', 'asc'],
        '-received_on' => ['received_on', 'desc'],
        'amount' => ['amount', 'asc'],
        '-amount' => ['amount', 'desc'],
    ];

    /** GET /api/revenues?category=&batch_id=&origin=manual|sale&from=&to=&search=&sort= */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Revenue::class);
        $this->validatePeriod($request);

        [$column, $direction] = self::SORTS[$request->query('sort')] ?? self::SORTS['-received_on'];

        $revenues = Revenue::query()
            ->with(['batch:id,code', 'user:id,name'])
            ->when($request->query('category'), fn ($q, $category) => $q->where('category', $category))
            ->when($request->integer('batch_id'), fn ($q, $id) => $q->where('batch_id', $id))
            ->when($request->query('origin'), fn ($q, $origin) => match ($origin) {
                'sale' => $q->whereNotNull('batch_output_id'),
                'manual' => $q->whereNull('batch_output_id'),
                default => $q,
            })
            ->when($request->date('from'), fn ($q, $from) => $q->whereDate('received_on', '>=', $from))
            ->when($request->date('to'), fn ($q, $to) => $q->whereDate('received_on', '<=', $to))
            ->when($request->string('search')->trim()->value(), fn ($q, $search) => $q->where('label', 'like', "%{$search}%"))
            ->orderBy($column, $direction)
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return RevenueResource::collection($revenues);
    }

    /** POST /api/revenues (recette manuelle) */
    public function store(RevenueRequest $request): JsonResponse
    {
        $revenue = new Revenue($request->validated());
        $revenue->user_id = $request->user()->id;
        $revenue->save();

        return (new RevenueResource($revenue->load(['batch', 'user'])))->response()->setStatusCode(201);
    }

    public function show(Revenue $revenue): RevenueResource
    {
        Gate::authorize('view', $revenue);

        return new RevenueResource($revenue->load(['batch', 'user']));
    }

    public function update(RevenueRequest $request, Revenue $revenue): RevenueResource
    {
        $revenue->update($request->validated());

        return new RevenueResource($revenue->load(['batch', 'user']));
    }

    public function destroy(Revenue $revenue): Response
    {
        Gate::authorize('delete', $revenue);

        $revenue->delete();

        return response()->noContent();
    }
}
