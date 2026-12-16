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
        // Anti force brute, deux limites cumulées :
        //  - 5 tentatives par minute pour un même compte depuis une même IP ;
        //  - 20 tentatives par minute depuis une même IP, tous comptes confondus
        //    (sinon on pourrait essayer un mot de passe courant sur des
        //    centaines de comptes : "password spraying").
        RateLimiter::for('login', function (Request $request) {
            return [
                Limit::perMinute(5)->by('account:'.Str::lower((string) $request->input('email')).'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        // Limite générale de l'API : 120 requêtes par minute par utilisateur
        // (ou par IP pour un invité) contre les abus et les boucles.
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Gate : autorisation qui ne porte pas sur un modèle précis.
        // Les données financières sont réservées au responsable d'exploitation.
        Gate::define('view-finances', fn (User $user) => $user->isManager());
    }
}
