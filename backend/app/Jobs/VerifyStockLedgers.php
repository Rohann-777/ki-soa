<?php

namespace App\Jobs;

use App\Enums\UserRole;
use App\Models\Input;
use App\Models\User;
use App\Notifications\LedgerTamperedNotification;
use App\Services\Stock\LedgerVerifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Contrôle cryptographique planifié de tous les journaux de stock (chaque nuit).
 * En cas d'altération : alerte dans le journal de sécurité et notification
 * des responsables de l'exploitation concernée.
 */
class VerifyStockLedgers implements ShouldQueue
{
    use Queueable;

    /** La vérification peut être longue sur un gros historique. */
    public int $timeout = 600;

    public function handle(LedgerVerifier $verifier): void
    {
        $checked = 0;
        $alteredByFarm = [];

        Input::withoutGlobalScopes()->chunkById(100, function ($inputs) use ($verifier, &$checked, &$alteredByFarm) {
            foreach ($inputs as $input) {
                $checked++;
                $report = $verifier->verify($input);

                if (! $report->isIntact()) {
                    $alteredByFarm[$input->farm_id][] = [
                        'input_id' => $input->id,
                        'input_name' => $input->name,
                        'problems' => count($report->problems),
                    ];
                    Log::channel('security')->alert('Altération du journal de stock détectée (contrôle planifié)', $report->toArray());
                }
            }
        });

        foreach ($alteredByFarm as $farmId => $inputs) {
            $managers = User::query()
                ->where('farm_id', $farmId)
                ->where('role', UserRole::Manager)
                ->where('is_active', true)
                ->get();

            Notification::send($managers, new LedgerTamperedNotification($inputs));
        }

        Log::info('Contrôle planifié du journal de stock terminé', [
            'inputs_checked' => $checked,
            'farms_altered' => array_keys($alteredByFarm),
        ]);
    }
}
