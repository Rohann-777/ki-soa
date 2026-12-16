<?php

namespace App\Console\Commands;

use App\Enums\BatchStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Batch;
use App\Models\Farm;
use App\Models\FeedDistribution;
use App\Models\Input;
use App\Models\User;
use App\Services\Feeding\FeedDistributionService;
use App\Services\Stock\LedgerVerifier;
use App\Services\Stock\StockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * php artisan demo:concurrence [--keep]
 *
 * Section 20 du cahier des charges : deux techniciens tentent au même moment
 * de distribuer les 5 derniers sacs d'aliment (250 kg) à deux lots.
 *
 * Deux processus PHP indépendants sont lancés en parallèle (comme deux
 * requêtes HTTP simultanées). Le premier garde le verrou 3 secondes pour
 * rendre le chevauchement visible. Le second attend le verrou, relit le stock
 * déjà vidé et est refusé : le stock ne devient jamais négatif.
 *
 * Fonctionne sur MySQL (SELECT … FOR UPDATE). Les données de démonstration
 * sont supprimées à la fin, sauf avec --keep.
 */
class ConcurrencyDemo extends Command
{
    protected $signature = 'demo:concurrence
        {--keep : Conserver les données de démonstration}
        {--worker= : (interne) rôle du processus enfant : A ou B}
        {--ids= : (interne) identifiants des données de démonstration}
        {--t0= : (interne) instant de départ commun}';

    protected $description = 'Démontre la gestion de la concurrence sur les derniers sacs d\'aliment';

    private const QUANTITY_KG = 250;

    public function handle(): int
    {
        if ($this->option('worker')) {
            return $this->runWorker($this->option('worker'));
        }

        // Elle crée puis supprime des données en SQL direct : jamais en production.
        if ($this->laravel->isProduction()) {
            $this->error('Démonstration refusée en production.');

            return self::FAILURE;
        }

        if (DB::getDriverName() === 'sqlite') {
            $this->error('Cette démonstration nécessite MySQL : SQLite ne gère pas SELECT … FOR UPDATE.');

            return self::FAILURE;
        }

        $ids = $this->createDemoData();
        $this->components->info('Stock initial : 250 kg (5 sacs de 50 kg). Hery et Lova demandent chacun 250 kg en même temps.');

        $t0 = (string) microtime(true);
        $command = fn (string $worker) => [PHP_BINARY, base_path('artisan'), 'demo:concurrence', "--worker={$worker}", '--ids='.implode(',', $ids), "--t0={$t0}"];
        $print = fn (string $type, string $output) => $this->output->write($output);

        $a = Process::start($command('A'), $print);
        $b = Process::start($command('B'), $print);
        $a->wait();
        $b->wait();

        $input = Input::find($ids['input']);
        $this->newLine();
        $this->table(['Stock final', 'Distributions acceptées', 'Journal de stock'], [[
            $input->quantity_available.' kg',
            FeedDistribution::where('input_id', $input->id)->count(),
            app(LedgerVerifier::class)->verify($input)->isIntact() ? '✔ intègre' : '✘ altéré',
        ]]);

        if ($this->option('keep')) {
            $this->line("Données conservées (exploitation #{$ids['farm']}).");
        } else {
            $this->deleteDemoData($ids['farm']);
            $this->line('Données de démonstration supprimées.');
        }

        return self::SUCCESS;
    }

    /** Processus enfant : une "requête" de distribution. */
    private function runWorker(string $worker): int
    {
        [$farm, $userA, $userB, $batchA, $batchB, $input] = array_map('intval', explode(',', $this->option('ids')));
        $t0 = (float) $this->option('t0');
        $log = fn (string $who, string $message) => $this->line(sprintf('[%5.2f s] %-5s %s', microtime(true) - $t0, $who, $message));

        $who = $worker === 'A' ? 'Hery' : 'Lova';

        if ($worker === 'A') {
            // Hery garde le verrou 3 s : pause après la consommation, avant le commit.
            FeedDistribution::creating(function () use ($log, $who) {
                $log($who, 'verrou obtenu, stock diminué, pause de 3 s avant validation…');
                sleep(3);
            });
        } else {
            usleep(800_000);   // Lova arrive pendant la pause de Hery
        }

        $log($who, 'demande '.self::QUANTITY_KG.' kg…');

        try {
            app(FeedDistributionService::class)->distribute(
                Batch::findOrFail($worker === 'A' ? $batchA : $batchB),
                Input::findOrFail($input),
                self::QUANTITY_KG,
                User::findOrFail($worker === 'A' ? $userA : $userB),
            );
            $log($who, '<info>ACCEPTÉE</info>');
        } catch (InsufficientStockException $e) {
            $log($who, "<comment>REFUSÉE</comment> : {$e->getMessage()}");
        }

        return self::SUCCESS;
    }

    /** @return array{farm: int, userA: int, userB: int, batchA: int, batchB: int, input: int} */
    private function createDemoData(): array
    {
        $farm = Farm::factory()->create(['name' => 'Ferme démo concurrence']);
        $hery = User::factory()->technician()->create(['farm_id' => $farm->id, 'name' => 'Hery']);
        $lova = User::factory()->technician()->create(['farm_id' => $farm->id, 'name' => 'Lova']);
        $batches = Batch::factory()->count(2)->create([
            'farm_id' => $farm->id, 'status' => BatchStatus::Active, 'started_on' => now()->subWeek(),
        ]);
        $input = Input::factory()->create(['farm_id' => $farm->id, 'name' => 'Aliment croissance (démo)']);
        app(StockService::class)->receive($input, self::QUANTITY_KG, 2600, $hery, 'Derniers sacs');

        return [
            'farm' => $farm->id, 'userA' => $hery->id, 'userB' => $lova->id,
            'batchA' => $batches[0]->id, 'batchB' => $batches[1]->id, 'input' => $input->id,
        ];
    }

    /**
     * Suppression SQL directe (contourne volontairement l'immuabilité des
     * mouvements) : ce ne sont que des données de démonstration.
     */
    private function deleteDemoData(int $farmId): void
    {
        DB::transaction(function () use ($farmId) {
            foreach (['feed_distributions', 'expenses', 'stock_forecasts', 'stock_movements', 'batches', 'productions', 'buildings', 'inputs'] as $table) {
                DB::table($table)->where('farm_id', $farmId)->delete();
            }
            DB::table('users')->where('farm_id', $farmId)->delete();
            DB::table('farms')->where('id', $farmId)->delete();
        });
    }
}
