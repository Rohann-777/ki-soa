<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Jeu de démonstration de Ki'soa :  php artisan migrate:fresh --seed
 *
 * Pas de WithoutModelEvents (présent par défaut dans Laravel) : les événements
 * des modèles portent des règles de l'application (exploitation renseignée,
 * effectif initial, immuabilité du journal, invalidation du cache, alertes).
 */
class DatabaseSeeder extends Seeder
{
    /** Mot de passe commun aux comptes de démonstration. */
    public const DEMO_PASSWORD = 'Kisoa2026!';

    public function run(): void
    {
        // Comptes au mot de passe public : jamais en production.
        if (app()->isProduction()) {
            $this->command?->error('Jeu de démonstration refusé en production (mots de passe publics).');

            return;
        }

        // Pendant le remplissage (import en masse) :
        //  - jobs exécutés immédiatement (alertes enregistrées en base) ;
        //  - aucun e-mail produit ;
        //  - prévisions calculées une seule fois à la fin de chaque simulation.
        config([
            'queue.default' => 'sync',
            'mail.default' => 'array',
            'kisoa.forecast.refresh_on_movement' => false,
        ]);

        $this->call([
            PlatformAdminSeeder::class,
            SoamiafaraSeeder::class,
            TsarahonenanaSeeder::class,
        ]);
    }
}
