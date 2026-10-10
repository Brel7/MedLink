<?php

namespace App\Notifications\Dossier;

use App\Models\Document;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Document publié au patient (PRA-06, R6) : message neutre, ni titre ni type, qui laisseraient
 * deviner un examen ou une pathologie. Le patient lit le document dans son espace, après connexion.
 */
class DocumentDisponible extends Notification implements ShouldQueue
{
    use Queueable;

    public const MESSAGE = 'Un nouveau document est disponible dans votre espace MedLink.';

    public int $tries = 3;

    public function __construct(public readonly Document $document) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /** File d'attente en retard : un document retiré entre-temps n'est plus annoncé. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->document->fresh()?->estPublie() === true;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Un nouveau document est disponible')
            ->greeting('Bonjour,')
            ->line(self::MESSAGE)
            ->action('Voir mes résultats', route('patient.documents.index'))
            ->line('Ce message ne contient aucune donnée médicale.')
            ->salutation('L’équipe MedLink');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['type' => 'dossier.document', 'message' => self::MESSAGE];
    }
}
