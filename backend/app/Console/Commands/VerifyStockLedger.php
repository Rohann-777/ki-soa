<?php

namespace App\Console\Commands;

use App\Models\Input;
use App\Services\Stock\LedgerVerifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * php artisan stock:verify [--farm=ID]
 *
 * Vérifie le journal de stock de chaque intrant et signale toute altération.
 * Code de sortie 1 si une anomalie est trouvée (exploitable par un script).
 */
class VerifyStockLedger extends Command
{
    protected $signature = 'stock:verify {--farm= : Limiter à une exploitation (identifiant)}';

    protected $description = "Vérifie l'intégrité cryptographique du journal de stock";

    public function handle(LedgerVerifier $verifier): int
    {
        // En console, aucun utilisateur n'est connecté : le scope d'isolation
        // ne s'applique pas, on peut parcourir toutes les exploitations.
        $inputs = Input::query()
            ->with('farm:id,name')
            ->when($this->option('farm'), fn ($q, $farmId) => $q->where('farm_id', $farmId))
            ->orderBy('farm_id')->orderBy('name')
            ->get();

        $rows = [];
        $altered = [];

        foreach ($inputs as $input) {
            $report = $verifier->verify($input);

            $rows[] = [
                $input->farm->name,
                $input->name,
                $report->movementsChecked,
                $report->isIntact() ? '<info>✔ intègre</info>' : '<error>✘ '.count($report->problems).' anomalie(s)</error>',
            ];

            if (! $report->isIntact()) {
                $altered[] = $report;
            }
        }

        $this->table(['Exploitation', 'Intrant', 'Mouvements', 'Journal'], $rows);

        foreach ($altered as $report) {
            $this->newLine();
            $this->error("Altération détectée — {$report->input->name} (intrant #{$report->input->id})");

            foreach ($report->problems as $problem) {
                $where = $problem['movement_id'] ? "mouvement #{$problem['movement_id']}" : 'solde';
                $this->line("  • {$where} : {$problem['problem']}");
            }

            Log::channel('security')->alert('Altération du journal de stock détectée', $report->toArray());
        }

        if ($altered !== []) {
            return self::FAILURE;
        }

        $this->components->info(count($rows).' journal(aux) vérifié(s) : aucune altération.');

        return self::SUCCESS;
    }
}
