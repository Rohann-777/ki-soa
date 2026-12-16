<?php

use App\Jobs\RecomputeAllForecasts;
use App\Jobs\VerifyStockLedgers;
use Illuminate\Support\Facades\Schedule;

/*
| Tâches planifiées de Ki'soa.
| En production, une seule entrée cron suffit :
|   * * * * * php /chemin/vers/backend/artisan schedule:run
| En développement : php artisan schedule:work
| Les jobs sont exécutés par le worker : php artisan queue:work
*/

// Cryptographie : contrôle de tous les journaux de stock, alerte si altération.
Schedule::job(new VerifyStockLedgers)->dailyAt('02:00')->name('controle-journal-stock');

// Module personnel : le temps qui passe rapproche la rupture, même sans mouvement.
Schedule::job(new RecomputeAllForecasts)->dailyAt('05:00')->name('recalcul-previsions');

// Sécurité : suppression des jetons d'API expirés depuis plus de 24 h.
Schedule::command('sanctum:prune-expired --hours=24')->dailyAt('03:00')->name('purge-jetons-expires');
