<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Stock\LedgerSigner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Une seule instance, construite à la première utilisation :
        // l'application démarre même sans clé, seules les opérations de stock échouent.
        $this->app->singleton(LedgerSigner::class, fn () => LedgerSigner::fromKey(config('kisoa.ledger.key')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Anti force brute : 5 tentatives de connexion par minute
        // pour un même couple email + adresse IP.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip());
        });

        // Gate : autorisation qui ne porte pas sur un modèle précis.
        // Les données financières sont réservées au responsable d'exploitation.
        Gate::define('view-finances', fn (User $user) => $user->isManager());
    }
}
