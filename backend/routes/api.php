<?php

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\Admin\FarmAdminController;
use App\Http\Controllers\Api\Admin\PlatformOverviewController;
use App\Http\Controllers\Api\Admin\UserAdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BatchController;
use App\Http\Controllers\Api\BatchOutputController;
use App\Http\Controllers\Api\BatchPerformanceController;
use App\Http\Controllers\Api\BuildingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\FarmSettingsController;
use App\Http\Controllers\Api\FeedDistributionController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\InputController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OptionsController;
use App\Http\Controllers\Api\ProductionController;
use App\Http\Controllers\Api\RationController;
use App\Http\Controllers\Api\RevenueController;
use App\Http\Controllers\Api\StockForecastController;
use App\Http\Controllers\Api\StockMovementController;
use Illuminate\Support\Facades\Route;

/*
| Toutes les routes de ce fichier sont préfixées par /api.
| "auth:sanctum" exige un jeton valide (en-tête Authorization: Bearer …),
| "active" refuse les comptes ou exploitations désactivés.
*/

Route::prefix('auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');
    });
});

// Listes de valeurs (enums) pour l'interface : tout utilisateur connecté.
Route::get('options', OptionsController::class)->middleware(['auth:sanctum', 'active'])->name('options');

// Notifications : tout utilisateur connecté (y compris l'administrateur).
Route::middleware(['auth:sanctum', 'active'])->prefix('notifications')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
});

/*
| Administration de la plateforme : exploitations, comptes, rôles.
| Réservée à l'administrateur, qui n'a pas accès aux données d'élevage.
*/
Route::middleware(['auth:sanctum', 'active', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('overview', PlatformOverviewController::class)->name('overview');
    Route::apiResource('farms', FarmAdminController::class)->except(['destroy']);
    Route::apiResource('users', UserAdminController::class)->except(['destroy']);
});

/*
| Données d'élevage : réservées au personnel d'une exploitation
| (responsable, technicien). Le détail des droits est dans les Policies.
*/
Route::middleware(['auth:sanctum', 'active', 'role:manager,technician'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('farm', [FarmSettingsController::class, 'show'])->name('farm.show');
    Route::patch('farm', [FarmSettingsController::class, 'update'])->name('farm.update');
    Route::get('staff', [FarmSettingsController::class, 'staff'])->name('staff.index');

    Route::apiResource('buildings', BuildingController::class);
    Route::apiResource('productions', ProductionController::class);

    // Avant apiResource : sinon "performance" serait pris pour un {batch}.
    Route::get('batches/performance', [BatchPerformanceController::class, 'index'])->name('batches.performance.index');
    Route::get('batches/{batch}/performance', [BatchPerformanceController::class, 'show'])->name('batches.performance.show');

    Route::apiResource('batches', BatchController::class);
    Route::post('batches/{batch}/start', [BatchController::class, 'start'])->name('batches.start');
    Route::post('batches/{batch}/complete', [BatchController::class, 'complete'])->name('batches.complete');
    Route::post('batches/{batch}/cancel', [BatchController::class, 'cancel'])->name('batches.cancel');
    Route::apiResource('batches.rations', RationController::class)->shallow()->except(['show']);
    Route::apiResource('batches.outputs', BatchOutputController::class)->shallow()->only(['index', 'store', 'destroy']);

    Route::apiResource('activities', ActivityController::class);

    // Finances : réservées au responsable (Gate "view-finances" dans les Policies).
    Route::get('finance/summary', [FinanceController::class, 'summary'])->name('finance.summary');
    Route::apiResource('expenses', ExpenseController::class);
    Route::apiResource('revenues', RevenueController::class);

    Route::apiResource('inputs', InputController::class);
    Route::get('inputs/{input}/movements', [StockMovementController::class, 'index'])->name('inputs.movements.index');
    Route::post('inputs/{input}/movements', [StockMovementController::class, 'store'])->name('inputs.movements.store');
    Route::get('inputs/{input}/ledger', [StockMovementController::class, 'ledger'])->name('inputs.ledger');

    // Module personnel : prévision de rupture d'aliment.
    Route::get('forecasts', [StockForecastController::class, 'index'])->name('forecasts.index');
    Route::post('forecasts/refresh', [StockForecastController::class, 'refresh'])->name('forecasts.refresh');

    // Pas de update/destroy : une distribution a produit un mouvement scellé.
    Route::apiResource('feed-distributions', FeedDistributionController::class)->only(['index', 'store', 'show']);
});
