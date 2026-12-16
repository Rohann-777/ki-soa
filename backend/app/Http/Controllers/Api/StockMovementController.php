<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Input\StoreStockMovementRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\Input;
use App\Services\Stock\LedgerVerifier;
use App\Services\Stock\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Journal de stock d'un intrant : consultation, saisie, vérification.
 * Le contrôleur ne calcule rien : il délègue au StockService et au LedgerVerifier.
 */
class StockMovementController extends Controller
{
    /** GET /api/inputs/{input}/movements */
    public function index(Input $input): AnonymousResourceCollection
    {
        Gate::authorize('view', $input);

        $movements = $input->stockMovements()
            ->with(['user:id,name', 'batch:id,code'])
            ->orderByDesc('id')
            ->paginate(20);

        return StockMovementResource::collection($movements);
    }

    /** POST /api/inputs/{input}/movements */
    public function store(StoreStockMovementRequest $request, Input $input, StockService $stock): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $movement = match ($data['type']) {
            'entry' => $stock->receive($input, $data['quantity'], $data['unit_price'] ?? null, $user, $data['reason'] ?? null),
            'exit' => $stock->withdraw($input, $data['quantity'], $user, $data['reason']),
            'adjustment' => $stock->adjust($input, $data['quantity'], $user, $data['reason']),
        };

        return (new StockMovementResource($movement->load('user:id,name')))
            ->response()
            ->setStatusCode(201);
    }

    /** GET /api/inputs/{input}/ledger : vérification cryptographique du journal */
    public function ledger(Input $input, LedgerVerifier $verifier): JsonResponse
    {
        Gate::authorize('view', $input);

        $report = $verifier->verify($input);

        if (! $report->isIntact()) {
            Log::channel('security')->alert('Altération du journal de stock détectée', $report->toArray());
        }

        return response()->json(['data' => $report->toArray()]);
    }
}
