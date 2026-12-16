<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ValidatesPeriodFilters;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ExpenseRequest;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ExpenseController extends Controller
{
    use ValidatesPeriodFilters;

    private const SORTS = [
        'spent_on' => ['spent_on', 'asc'],
        '-spent_on' => ['spent_on', 'desc'],
        'amount' => ['amount', 'asc'],
        '-amount' => ['amount', 'desc'],
    ];

    /** GET /api/expenses?category=&batch_id=&origin=manual|purchase|activity&from=&to=&search=&sort= */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Expense::class);
        $this->validatePeriod($request);

        [$column, $direction] = self::SORTS[$request->query('sort')] ?? self::SORTS['-spent_on'];

        $expenses = Expense::query()
            ->with(['batch:id,code', 'user:id,name'])
            ->when($request->query('category'), fn ($q, $category) => $q->where('category', $category))
            ->when($request->integer('batch_id'), fn ($q, $id) => $q->where('batch_id', $id))
            ->when($request->query('origin'), fn ($q, $origin) => match ($origin) {
                'purchase' => $q->whereNotNull('stock_movement_id'),
                'activity' => $q->whereNotNull('activity_id'),
                'manual' => $q->whereNull('stock_movement_id')->whereNull('activity_id'),
                default => $q,
            })
            ->when($request->date('from'), fn ($q, $from) => $q->whereDate('spent_on', '>=', $from))
            ->when($request->date('to'), fn ($q, $to) => $q->whereDate('spent_on', '<=', $to))
            ->when($request->string('search')->trim()->value(), fn ($q, $search) => $q->where('label', 'like', "%{$search}%"))
            ->orderBy($column, $direction)
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return ExpenseResource::collection($expenses);
    }

    /** POST /api/expenses (dépense manuelle) */
    public function store(ExpenseRequest $request): JsonResponse
    {
        $expense = new Expense($request->validated());
        $expense->user_id = $request->user()->id;
        $expense->save();

        return (new ExpenseResource($expense->load(['batch', 'user'])))->response()->setStatusCode(201);
    }

    public function show(Expense $expense): ExpenseResource
    {
        Gate::authorize('view', $expense);

        return new ExpenseResource($expense->load(['batch', 'user']));
    }

    public function update(ExpenseRequest $request, Expense $expense): ExpenseResource
    {
        $expense->update($request->validated());

        return new ExpenseResource($expense->load(['batch', 'user']));
    }

    public function destroy(Expense $expense): Response
    {
        Gate::authorize('delete', $expense);

        $expense->delete();

        return response()->noContent();
    }
}
