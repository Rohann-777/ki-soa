<?php

/*
| Paramètres propres à Ki'soa.
*/

return [

    'ledger' => [
        /*
        | Clé secrète du journal de stock (HMAC-SHA256), distincte d'APP_KEY.
        | Générée par : php artisan ledger:key
        | La changer rend invalides tous les sceaux déjà calculés.
        */
        'key' => env('LEDGER_KEY'),
    ],

    'forecast' => [
        /*
        | Recalcul automatique de la prévision de rupture après chaque mouvement
        | d'aliment. Désactivé pendant un import en masse (jeu de démonstration),
        | où les prévisions sont calculées une seule fois à la fin.
        */
        'refresh_on_movement' => (bool) env('FORECAST_REFRESH_ON_MOVEMENT', true),
    ],

];
