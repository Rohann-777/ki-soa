<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\FarmStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Supervision de la plateforme : chiffres globaux, sans aucune donnée
 * d'élevage ni donnée financière des exploitations.
 */
class PlatformOverviewController extends Controller
{
    /** GET /api/admin/overview */
    public function __invoke(): JsonResponse
    {
        $farms = Farm::query()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $users = User::query()->selectRaw('role, COUNT(*) AS total')->where('is_active', true)->groupBy('role')->pluck('total', 'role');

        return response()->json(['data' => [
            'farms' => collect(FarmStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($farms[$s->value] ?? 0)]),
            'active_users' => collect(UserRole::cases())->mapWithKeys(fn ($r) => [$r->value => (int) ($users[$r->value] ?? 0)]),
            'inactive_users' => User::where('is_active', false)->count(),
        ]]);
    }
}
