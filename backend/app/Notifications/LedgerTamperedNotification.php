<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte de sécurité : le contrôle cryptographique a détecté une modification
 * du journal de stock faite en dehors de l'application.
 */
class LedgerTamperedNotification extends Notification
{
    use Queueable;

    /**
     * @param  list<array{input_id: int, input_name: string, problems: int}>  $inputs
     */
    public function __construct(public array $inputs) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->error()
            ->subject("Ki'soa — ALERTE SÉCURITÉ : journal de stock altéré")
            ->greeting("Bonjour {$notifiable->name},")
            ->line($this->message());

        foreach ($this->inputs as $input) {
            $mail->line("• {$input['input_name']} : {$input['problems']} anomalie(s)");
        }

        return $mail->line('Les mouvements concernés ont été modifiés directement dans la base de données. Vérifiez les accès au serveur.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'ledger_tampered',
            'message' => $this->message(),
            'inputs' => $this->inputs,
        ];
    }

    private function message(): string
    {
        return sprintf(
            'Alerte sécurité : le journal de stock a été modifié en dehors de l\'application (%d intrant(s) concerné(s)).',
            count($this->inputs),
        );
    }
}
