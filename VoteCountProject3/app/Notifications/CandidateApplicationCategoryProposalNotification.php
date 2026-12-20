<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CandidateApplicationCategoryProposalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $candidateName,
        private readonly string $electionUuid,
        private readonly string $electionTitle,
        private readonly string $applicationUuid,
        private readonly string $categoryName,
        private readonly string $token,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim(config('app.frontend_url'), '/')
            ."/candidatures/{$this->electionUuid}/{$this->applicationUuid}/categorie"
            .'?token='.urlencode($this->token);

        return (new MailMessage)
            ->subject('Confirmation de votre catégorie de candidature')
            ->greeting('Bonjour '.$this->candidateName.',')
            ->line('Pour l’élection « '.$this->electionTitle.' », l’organisateur vous propose la catégorie « '.$this->categoryName.' ».')
            ->line('Confirmez cette catégorie ou choisissez-en une autre. Si vous en choisissez une autre, l’organisateur devra valider votre choix avant de finaliser l’approbation.')
            ->action('Répondre à la proposition', $url)
            ->line('Ce lien expire dans 7 jours et ne peut être utilisé qu’une seule fois.');
    }
}
