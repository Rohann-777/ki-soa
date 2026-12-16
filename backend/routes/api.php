<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BuildingController;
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

/*
| Données d'élevage : réservées au personnel d'une exploitation
| (responsable, technicien). Le détail des droits est dans les Policies.
*/
Route::middleware(['auth:sanctum', 'active', 'role:manager,technician'])->group(function () {
    Route::apiResource('buildings', BuildingController::class);
});
