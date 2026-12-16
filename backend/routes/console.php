<?php

use App\Jobs\RecomputeAllForecasts;
use Illuminate\Support\Facades\Schedule;

/*
| Tâches planifiées de Ki'soa.
| En production, une seule entrée cron suffit :
|   * * * * * php /chemin/vers/backend/artisan schedule:run
| En développement : php artisan schedule:work
| Les jobs sont exécutés par le worker : php artisan queue:work
*/

// Module personnel : le temps qui passe rapproche la rupture, même sans mouvement.
Schedule::job(new RecomputeAllForecasts)->dailyAt('05:00')->name('recalcul-previsions');
