<?php

namespace Database\Seeders;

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
 * Seconde exploitation, plus petite : elle sert à démontrer l'isolation des
 * données (un compte de Soamiafara ne voit rien de Tsarahonenana, et
 * inversement), y compris des noms d'aliments et de lots identiques.
 */
class TsarahonenanaSeeder extends Seeder
{
    use CreatesFarmStaff;

    private const DAYS = 45;

    public function run(): void
    {
        $start = Carbon::today()->subDays(self::DAYS);
        Carbon::setTestNow($start->copy()->setTime(8, 0));

        $farm = Farm::create([
            'name' => 'Ferme Tsarahonenana',
            'location' => 'Ambatolampy — Vakinankaratra',
            'type' => FarmType::Finish,
            'capacity' => 60,
            'status' => FarmStatus::Active,
            'target_coverage_days' => 21,
        ]);

        $fanja = $this->staff($farm, UserRole::Manager, 'Fanja Rasoanaivo', 'fanja@tsarahonenana.test', '+261 34 61 902 33');
        $andry = $this->staff($farm, UserRole::Technician, 'Andry Rakotondrabe', 'andry@tsarahonenana.test', '+261 38 20 147 56');
        $farm->update(['manager_id' => $fanja->id]);

        $porcherie = $farm->buildings()->create(['code' => 'ENG-01', 'name' => 'Porcherie principale', 'type' => 'finishing', 'capacity' => 60, 'commissioned_on' => '2022-08-01']);
        $charcutier = $farm->productions()->create(['name' => 'Porc charcutier', 'unit' => 'tête']);

        $stock = app(StockService::class);
        $input = fn (array $a, int $initial = 0) => $stock->createInput($a + ['unit' => 'kg', 'category' => 'feed'], $initial, $fanja);

        $feeds = [
            'croissance' => $input(['name' => 'Provende croissance porc', 'alert_threshold' => 150, 'unit_price' => 2300, 'package_size' => 50, 'lead_time_days' => 5], 600),
            'son' => $input(['name' => 'Son de riz', 'alert_threshold' => 25, 'unit_price' => 600, 'package_size' => 40, 'lead_time_days' => 2], 150),
        ];
        $supplies = [
            'vaccin' => $input(['name' => 'Vaccin rouget', 'category' => 'veterinary', 'unit' => 'dose', 'alert_threshold' => 10, 'unit_price' => 1250, 'lead_time_days' => 10], 40),
            'ivermectine' => $input(['name' => 'Ivermectine 1 %', 'category' => 'medicine', 'unit' => 'dose', 'alert_threshold' => 10, 'unit_price' => 380, 'lead_time_days' => 5], 40),
            'chaux' => $input(['name' => 'Chaux vive', 'category' => 'disinfectant', 'unit' => 'kg', 'alert_threshold' => 10, 'unit_price' => 950, 'package_size' => 25, 'lead_time_days' => 3], 50),
        ];

        (new FarmSimulator($farm, $fanja, [$andry], $feeds, $supplies, [
            'seed' => 4512,
            'feed_prices' => ['croissance' => 2300, 'son' => 600],
            'sale_price_per_kg' => 11200,
            'reorder_days' => 5,
            'order_days' => 21,
            'salaries' => 280000,
            'energy' => [40000, 60000],
            'manure' => [25000, 40000],
        ]))->run($start, self::DAYS, [[
            'code' => 'LOT-'.$start->format('Y').'-01', 'building' => $porcherie, 'production' => $charcutier,
            'start' => 0, 'heads' => 30, 'weight' => 23.0, 'daily_gain' => 0.68,
            'purchase_price' => 220000, 'supplier' => 'Élevage Mahatsara, Antanifotsy',
            'rations' => [
                ['slot' => 'provende', 'from' => 0, 'feed' => 'croissance', 'kg' => 1.6],
                ['slot' => 'complement', 'from' => 0, 'feed' => 'son', 'kg' => 0.25],
            ],
            'mortalities' => [[25, 1, 'Mort subite, sans symptôme observé la veille.']],
        ]]);
    }
}
