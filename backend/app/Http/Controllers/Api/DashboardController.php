<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Services\Dashboard\DashboardService;
use App\Support\FarmStatsCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    /**
     * GET /api/dashboard
     *
     * Partie technique : tout le personnel. Partie financière : le responsable
     * seulement. Les deux sont mises en cache par exploitation (la date du
     * jour fait partie de la clé : "ce mois-ci" change à minuit). Le compteur
     * de notifications, propre à chaque utilisateur, n'est jamais mis en cache.
     */
    public function __invoke(Request $request, DashboardService $dashboard, FarmStatsCache $cache): JsonResponse
    {
        Gate::authorize('viewAny', Batch::class);

        $user = $request->user();
        $farmId = $user->farm_id;
        $day = today()->toDateString();

        $data = $cache->remember($farmId, "dashboard:technical:{$day}", fn () => $dashboard->technical($farmId));

        if ($user->can('view-finances')) {
            $data['finance'] = $cache->remember($farmId, "dashboard:finance:{$day}", fn () => $dashboard->finance($farmId));
        }

        $data['unread_notifications'] = $user->unreadNotifications()->count();

        return response()->json(['data' => $data]);
    }
}
