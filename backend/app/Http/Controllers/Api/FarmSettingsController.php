<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\FarmResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * L'exploitation de l'utilisateur connecté et son équipe.
 */
class FarmSettingsController extends Controller
{
    /** GET /api/farm */
    public function show(Request $request): FarmResource
    {
        return new FarmResource($request->user()->farm->load('manager'));
    }

    /**
     * PATCH /api/farm : paramètre propre au métier, réglé par le responsable
     * (couverture cible utilisée par la prévision de rupture).
     */
    public function update(Request $request): FarmResource
    {
        abort_unless($request->user()->isManager(), 403, 'Seul le responsable règle les paramètres de l\'exploitation.');

        $farm = $request->user()->farm;
        $farm->update($request->validate([
            'target_coverage_days' => ['required', 'integer', 'min:1', 'max:180'],
        ]));

        return new FarmResource($farm->load('manager'));
    }

    /** GET /api/staff : membres actifs de l'exploitation (listes de sélection, filtres) */
    public function staff(Request $request): JsonResponse
    {
        $staff = $request->user()->farm->users()
            ->where('is_active', true)
            ->whereIn('role', [UserRole::Manager, UserRole::Technician])
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        return response()->json(['data' => $staff->map(fn ($u) => [
            'id' => $u->id, 'name' => $u->name, 'role' => ['value' => $u->role->value, 'label' => $u->role->label()],
        ])]);
    }
}
