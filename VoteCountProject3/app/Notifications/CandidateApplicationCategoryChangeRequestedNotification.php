<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CandidateApplicationCategoryChangeRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $candidateName,
        private readonly string $electionTitle,
        private readonly string $categoryName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Catégorie à valider pour une candidature')
            ->greeting('Bonjour,')
            ->line($this->candidateName.' a demandé la catégorie « '.$this->categoryName.' » pour l’élection « '.$this->electionTitle.' ».')
            ->line('Veuillez examiner ce choix dans la liste des candidatures reçues avant de finaliser son approbation.');
    }
}
