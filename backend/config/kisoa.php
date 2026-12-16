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

];
