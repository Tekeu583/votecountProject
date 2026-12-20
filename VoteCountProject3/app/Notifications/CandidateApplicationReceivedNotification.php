<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CandidateApplicationReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $candidateName,
        private readonly string $electionTitle,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirmation de réception de votre candidature')
            ->greeting('Bonjour '.$this->candidateName.',')
            ->line('Nous avons bien reçu votre candidature à l’élection « '.$this->electionTitle.' ».')
            ->line('Votre dossier est en attente d’examen par l’organisateur.')
            ->line('Vous pourrez consulter son statut depuis la page de candidature en demandant un code de suivi envoyé à cette adresse email.')
            ->salutation('L’équipe VoteCount');
    }
}
