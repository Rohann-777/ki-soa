<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Input\StoreInputRequest;
use App\Http\Requests\Input\UpdateInputRequest;
use App\Http\Resources\InputResource;
use App\Models\Input;
use App\Services\Stock\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class InputController extends Controller
{
    /** GET /api/inputs?search=&category=&critical=1&active=1 */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Input::class);

        $inputs = Input::query()
            ->when($request->string('search')->trim()->value(), fn ($q, $search) => $q->where('name', 'like', "%{$search}%"))
            ->when($request->query('category'), fn ($q, $category) => $q->where('category', $category))
            ->when($request->boolean('critical'), fn ($q) => $q->critical())
            ->when($request->has('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('name')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100))
            ->withQueryString();

        return InputResource::collection($inputs);
    }

    /** POST /api/inputs */
    public function store(StoreInputRequest $request, StockService $stock): JsonResponse
    {
        $input = $stock->createInput(
            $request->safe()->except('initial_quantity'),
            $request->validated('initial_quantity'),
            $request->user(),
        );

        return (new InputResource($input))->response()->setStatusCode(201);
    }

    /** GET /api/inputs/{input} */
    public function show(Input $input): InputResource
    {
        Gate::authorize('view', $input);

        return new InputResource($input);
    }

    /** PUT|PATCH /api/inputs/{input} */
    public function update(UpdateInputRequest $request, Input $input): InputResource
    {
        $input->update($request->validated());

        return new InputResource($input);
    }

    /** DELETE /api/inputs/{input} */
    public function destroy(Input $input): Response|JsonResponse
    {
        Gate::authorize('delete', $input);

        if ($input->stockMovements()->exists()) {
            return response()->json([
                'message' => 'Cet intrant a un historique de mouvements : désactivez-le plutôt que de le supprimer.',
            ], 409);
        }

        $input->delete();

        return response()->noContent();
    }
}
