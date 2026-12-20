<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CandidateApplicationStatusCodeNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Code de suivi de candidature VoteCount')
            ->greeting('Bonjour,')
            ->line('Voici le code permettant de consulter le statut de votre candidature :')
            ->line('**'.$this->code.'**')
            ->line('Ce code expire dans 5 minutes et ne peut être utilisé qu’une seule fois.')
            ->line('Si vous n’avez pas demandé ce code, ignorez ce message.')
            ->salutation('L’équipe VoteCount');
    }
}
