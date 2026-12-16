<?php

namespace App\Notifications;

use App\Models\Input;
use App\Support\Decimal;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte de stock critique envoyée aux responsables de l'exploitation.
 *
 * Canaux :
 *  - database : enregistrée dans la table notifications, affichée dans
 *    l'application (cloche) via GET /api/notifications ;
 *  - mail     : copie par e-mail. En développement, MAIL_MAILER=log écrit
 *    l'e-mail dans storage/logs/laravel.log au lieu de l'envoyer.
 */
class CriticalStockNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Input $input,
        public string $quantity,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Ki'soa — stock critique : {$this->input->name}")
            ->greeting("Bonjour {$notifiable->name},")
            ->line($this->message())
            ->line(sprintf(
                'Stock actuel : %s %s — seuil d\'alerte : %s %s.',
                Decimal::format($this->quantity), $this->input->unit,
                Decimal::format($this->input->alert_threshold), $this->input->unit,
            ))
            ->line('Pensez à passer commande auprès de votre fournisseur.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'stock_critical',
            'message' => $this->message(),
            'input_id' => $this->input->id,
            'input_name' => $this->input->name,
            'quantity' => $this->quantity,
            'alert_threshold' => $this->input->alert_threshold,
            'unit' => $this->input->unit,
        ];
    }

    private function message(): string
    {
        return "Alerte : le stock de l'intrant {$this->input->name} est inférieur au seuil minimum défini.";
    }
}
