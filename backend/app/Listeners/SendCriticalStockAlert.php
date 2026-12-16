<?php

namespace App\Listeners;

use App\Enums\UserRole;
use App\Events\StockCritical;
use App\Models\User;
use App\Notifications\CriticalStockNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Prévient les responsables actifs de l'exploitation qu'un stock est critique.
 *
 * ShouldQueue : l'envoi (base + e-mail) est fait par le worker de queue,
 * pas pendant la requête du technicien qui distribue l'aliment.
 */
class SendCriticalStockAlert implements ShouldQueue
{
    public function handle(StockCritical $event): void
    {
        $managers = User::query()
            ->where('farm_id', $event->input->farm_id)
            ->where('role', UserRole::Manager)
            ->where('is_active', true)
            ->get();

        Notification::send($managers, new CriticalStockNotification($event->input, $event->quantity));

        Log::info('Alerte de stock critique envoyée', [
            'input_id' => $event->input->id,
            'quantity' => $event->quantity,
            'recipients' => $managers->pluck('id')->all(),
        ]);
    }
}
