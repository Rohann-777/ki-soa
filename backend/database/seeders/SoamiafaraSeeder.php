<?php

namespace Database\Seeders;

use App\Enums\BuildingState;
use App\Enums\FarmStatus;
use App\Enums\FarmType;
use App\Enums\UserRole;
use App\Models\Farm;
use App\Services\Stock\StockService;
use Database\Seeders\Concerns\CreatesFarmStaff;
use Database\Seeders\Simulation\FarmSimulator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Exploitation principale de démonstration : Fiompiana Soamiafara, élevage
 * porcin engraisseur près d'Antsirabe (Vakinankaratra).
 *
 * Scénario (~7 mois, dates relatives à aujourd'hui) :
 *  - 2 lots de porcs charcutiers terminés et vendus (le 2e plus performant) ;
 *  - 1 lot de porcs charcutiers et 1 lot de porcelets sevrés en cours ;
 *  - 1 lot planifié qui démarrera dans 3 semaines ;
 *  - un bâtiment en maintenance (toiture) ;
 *  - 2 jours avant la fin, l'inventaire révèle des sacs de provende croissance
 *    abîmés par l'humidité : alerte de stock critique, prévision "commander
 *    maintenant", et la livraison n'est pas encore arrivée.
 */
class SoamiafaraSeeder extends Seeder
{
    use CreatesFarmStaff;

    private const DAYS = 225;

    public function run(): void
    {
        $start = Carbon::today()->subDays(self::DAYS);
        Carbon::setTestNow($start->copy()->setTime(8, 0));   // l'exploitation existe depuis le début de l'historique

        $farm = Farm::create([
            'name' => 'Fiompiana Soamiafara',
            'location' => 'Andranomafana, Antsirabe II — Vakinankaratra',
            'type' => FarmType::Finish,
            'capacity' => 412,
            'status' => FarmStatus::Active,
            'target_coverage_days' => 30,
        ]);

        $haingo = $this->staff($farm, UserRole::Manager, 'Haingo Rakotomalala', 'haingo@soamiafara.test', '+261 34 07 215 48');
        $tojo = $this->staff($farm, UserRole::Technician, 'Tojo Andrianaivo', 'tojo@soamiafara.test', '+261 33 12 608 91');
        $mialy = $this->staff($farm, UserRole::Technician, 'Mialy Razafindrabe', 'mialy@soamiafara.test', '+261 32 45 370 12');
        $farm->update(['manager_id' => $haingo->id]);

        $building = fn (array $a) => $farm->buildings()->create($a);
        $ps01 = $building(['code' => 'PS-01', 'name' => 'Post-sevrage A', 'type' => 'nursery', 'capacity' => 80, 'location' => 'Bloc nord', 'commissioned_on' => '2019-03-01']);
        $eng01 = $building(['code' => 'ENG-01', 'name' => 'Engraissement Nord', 'type' => 'finishing', 'capacity' => 120, 'location' => 'Bloc nord', 'commissioned_on' => '2018-06-15']);
        $eng02 = $building(['code' => 'ENG-02', 'name' => 'Engraissement Sud', 'type' => 'finishing', 'capacity' => 120, 'location' => 'Bloc sud', 'commissioned_on' => '2021-02-01']);
        $building(['code' => 'ENG-03', 'name' => 'Engraissement Est', 'type' => 'finishing', 'capacity' => 80, 'location' => 'Bloc est — toiture en réfection', 'state' => BuildingState::Maintenance, 'commissioned_on' => '2016-09-01']);
        $building(['code' => 'QUA-01', 'name' => 'Quarantaine', 'type' => 'quarantine', 'capacity' => 12, 'location' => 'À l\'écart, près du portail', 'commissioned_on' => '2020-01-10']);

        $charcutier = $farm->productions()->create(['name' => 'Porc charcutier', 'unit' => 'tête', 'description' => 'Engraissement de 22-25 kg à 105-115 kg vif.']);
        $porcelet = $farm->productions()->create(['name' => 'Porcelet sevré', 'unit' => 'tête', 'description' => 'Post-sevrage de 7-8 kg à 25 kg.']);

        $stock = app(StockService::class);
        $input = fn (array $a, int $initial = 0) => $stock->createInput($a + ['unit' => 'kg', 'category' => 'feed'], $initial, $haingo);

        $feeds = [
            'demarrage' => $input(['name' => 'Provende démarrage porcelet', 'alert_threshold' => 120, 'unit_price' => 3100, 'package_size' => 25, 'lead_time_days' => 5]),
            'croissance' => $input(['name' => 'Provende croissance porc', 'alert_threshold' => 300, 'unit_price' => 2250, 'package_size' => 50, 'lead_time_days' => 7], 1500),
            'finition' => $input(['name' => 'Provende finition porc', 'alert_threshold' => 300, 'unit_price' => 2100, 'package_size' => 50, 'lead_time_days' => 7]),
            'son' => $input(['name' => 'Son de riz', 'alert_threshold' => 50, 'unit_price' => 550, 'package_size' => 40, 'lead_time_days' => 3], 300),
        ];

        $supplies = [
            'vaccin' => $input(['name' => 'Vaccin rouget', 'category' => 'veterinary', 'unit' => 'dose', 'alert_threshold' => 20, 'unit_price' => 1200, 'lead_time_days' => 10], 120),
            'ivermectine' => $input(['name' => 'Ivermectine 1 %', 'category' => 'medicine', 'unit' => 'dose', 'alert_threshold' => 20, 'unit_price' => 350, 'lead_time_days' => 5], 150),
            'chaux' => $input(['name' => 'Chaux vive', 'category' => 'disinfectant', 'unit' => 'kg', 'alert_threshold' => 20, 'unit_price' => 900, 'package_size' => 25, 'lead_time_days' => 3], 100),
        ];
        $input(['name' => 'Gasoil groupe électrogène', 'category' => 'fuel', 'unit' => 'L', 'alert_threshold' => 10, 'unit_price' => 5200, 'lead_time_days' => 1], 40);

        // Rations des porcs charcutiers : provende croissance puis finition, complément de son de riz.
        $charcutierRations = [
            ['slot' => 'provende', 'from' => 0, 'feed' => 'croissance', 'kg' => 1.6],
            ['slot' => 'provende', 'from' => 70, 'feed' => 'finition', 'kg' => 2.3],
            ['slot' => 'complement', 'from' => 0, 'feed' => 'son', 'kg' => 0.2],
        ];
        $year = fn (int $offset) => $start->copy()->addDays($offset)->format('Y');

        $plans = [
            [
                'code' => sprintf('LOT-%s-01', $year(0)), 'building' => $eng01, 'production' => $charcutier,
                'start' => 0, 'heads' => 48, 'weight' => 24.5, 'daily_gain' => 0.70,
                'purchase_price' => 215000, 'supplier' => 'Élevage Rasolofo, Betafo',
                'rations' => $charcutierRations,
                'mortalities' => [[20, 1, 'Diarrhée profuse et déshydratation, traitement sans succès.'], [61, 1, 'Boiterie sévère, euthanasie sur avis du vétérinaire.']],
                'sales' => [[140, 20, 106], [147, 26, 109]],
                'complete' => 147,
            ],
            [
                'code' => sprintf('LOT-%s-02', $year(40)), 'building' => $eng02, 'production' => $charcutier,
                'start' => 40, 'heads' => 52, 'weight' => 23.0, 'daily_gain' => 0.74,
                'purchase_price' => 210000, 'supplier' => 'Ferme Fanantenana, Ambano',
                'rations' => $charcutierRations,
                'mortalities' => [[75, 1, 'Toux et fièvre : suspicion de pneumonie.']],
                'sales' => [[143, 25, 110], [150, 26, 114]],
                'complete' => 150,
            ],
            [
                'code' => sprintf('LOT-%s-03', $year(160)), 'building' => $eng01, 'production' => $charcutier,
                'start' => 160, 'heads' => 55, 'weight' => 22.0, 'daily_gain' => 0.72,
                'purchase_price' => 205000, 'supplier' => 'Élevage Rasolofo, Betafo',
                'rations' => $charcutierRations,
                'mortalities' => [[30, 1, 'Retard de croissance marqué, cachexie.']],
            ],
            [
                'code' => sprintf('LOT-%s-04', $year(200)), 'building' => $ps01, 'production' => $porcelet,
                'start' => 200, 'heads' => 64, 'weight' => 8.0, 'daily_gain' => 0.42,
                'purchase_price' => 85000, 'supplier' => 'Maternité Tsiry, Vinaninkarena',
                'rations' => [['slot' => 'provende', 'from' => 0, 'feed' => 'demarrage', 'kg' => 0.65]],
                'mortalities' => [[10, 2, 'Diarrhée post-sevrage.']],
            ],
            [
                // Lot planifié : créé il y a 3 jours, démarrera dans 3 semaines.
                'code' => sprintf('LOT-%s-05', $year(self::DAYS + 22)), 'building' => $eng02, 'production' => $charcutier,
                'created' => self::DAYS - 3, 'start' => self::DAYS + 22, 'heads' => 50, 'weight' => 23.0, 'daily_gain' => 0.72,
                'rations' => [],
                'notes' => 'Porcelets réservés auprès de la Ferme Fanantenana.',
            ],
        ];

        (new FarmSimulator($farm, $haingo, [$tojo, $mialy], $feeds, $supplies, [
            'seed' => 2026,
            'feed_prices' => ['demarrage' => 3100, 'croissance' => 2250, 'finition' => 2100, 'son' => 550],
            'sale_price_per_kg' => 11500,
            'reorder_days' => 6,
            'order_days' => 30,
            'salaries' => 560000,
            'energy' => [95000, 135000],
            'manure' => [60000, 90000],
            // Fin du scénario : livraison de provende croissance en attente…
            'freeze' => ['croissance' => self::DAYS - 2],
            // … et l'inventaire révèle des sacs abîmés par l'humidité.
            'events' => [
                self::DAYS - 2 => fn (FarmSimulator $sim) => $sim->adjustStock('croissance', 280,
                    'Inventaire : sacs abîmés par l\'humidité (fuite de toiture du magasin).'),
            ],
        ]))->run($start, self::DAYS, $plans);
    }
}
