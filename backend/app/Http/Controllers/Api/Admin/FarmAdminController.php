<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FarmRequest;
use App\Http\Resources\FarmResource;
use App\Models\Farm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Administration des exploitations (locataires de la plateforme).
 * Pas de suppression : une exploitation se suspend ou s'archive, son
 * historique est conservé.
 */
class FarmAdminController extends Controller
{
    /** GET /api/admin/farms?status=&search= */
    public function index(Request $request): AnonymousResourceCollection
    {
        $farms = Farm::query()
            ->with('manager:id,name')
            ->withCount('users')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->string('search')->trim()->value(), fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$s}%")->orWhere('location', 'like', "%{$s}%")))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return FarmResource::collection($farms);
    }

    /** POST /api/admin/farms */
    public function store(FarmRequest $request): JsonResponse
    {
        $farm = Farm::create($request->validated());

        Log::channel('security')->info('Exploitation créée', ['by' => $request->user()->id, 'farm_id' => $farm->id]);

        return (new FarmResource($farm->refresh()))->response()->setStatusCode(201);
    }

    /** GET /api/admin/farms/{farm} */
    public function show(Farm $farm): FarmResource
    {
        return new FarmResource($farm->load('manager')->loadCount('users'));
    }

    /** PATCH /api/admin/farms/{farm} : y compris suspension (status) et désignation du responsable */
    public function update(FarmRequest $request, Farm $farm): FarmResource
    {
        $before = $farm->status;
        $farm->update($request->validated());

        if ($farm->status !== $before) {
            Log::channel('security')->warning('Statut d\'exploitation modifié', [
                'by' => $request->user()->id, 'farm_id' => $farm->id, 'from' => $before->value, 'to' => $farm->status->value,
            ]);
        }

        return new FarmResource($farm->load('manager')->loadCount('users'));
    }
}
