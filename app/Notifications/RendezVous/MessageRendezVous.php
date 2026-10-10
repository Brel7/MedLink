<?php

namespace App\Notifications\RendezVous;

use App\Models\RendezVous;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Partie commune des emails de rendez-vous (RG-08) : date, heure et clinique seulement. Ni spécialité,
 * ni praticien, ni motif : ils laisseraient deviner une pathologie.
 */
final class MessageRendezVous
{
    /** @return array{date: string, heure: string, clinique: string, adresse: string|null} */
    public static function details(RendezVous $rdv): array
    {
        /** @var CarbonImmutable $debut locale() avec argument renvoie la date, pas la locale courante */
        $debut = $rdv->debut->setTimezone((string) config('medlink.agenda.timezone'))->locale('fr');

        return [
            'date' => $debut->isoFormat('dddd D MMMM YYYY'),
            'heure' => $debut->format('H:i'),
            'clinique' => 'Clinique MedLink '.$rdv->clinique->nom,
            'adresse' => $rdv->clinique->adresse,
        ];
    }

    public static function ligne(RendezVous $rdv): string
    {
        $details = self::details($rdv);

        return "le {$details['date']} à {$details['heure']}, {$details['clinique']}";
    }

    /** Créneau proposé : « mardi 20 octobre 2026 à 09:00, Clinique MedLink Tunis ». */
    public static function creneau(CarbonImmutable $debut, string $cliniqueNom): string
    {
        /** @var CarbonImmutable $local locale() avec argument renvoie la date */
        $local = $debut->setTimezone((string) config('medlink.agenda.timezone'))->locale('fr');

        return $local->isoFormat('dddd D MMMM YYYY').' à '.$local->format('H:i').", Clinique MedLink {$cliniqueNom}";
    }

    /** @param  list<string>  $lignes */
    public static function mail(string $sujet, RendezVous $rdv, array $lignes, ?string $action = null, ?string $url = null): MailMessage
    {
        $details = self::details($rdv);
        $message = (new MailMessage)->subject($sujet)->greeting('Bonjour,');

        foreach ($lignes as $ligne) {
            $message->line($ligne);
        }

        $message->line("**Date :** {$details['date']}")
            ->line("**Heure :** {$details['heure']}")
            ->line("**Lieu :** {$details['clinique']}".($details['adresse'] ? " — {$details['adresse']}" : ''));

        if ($action !== null && $url !== null) {
            $message->action($action, $url);
        }

        return $message
            ->line('Ce message ne contient aucune donnée médicale.')
            ->salutation('L’équipe MedLink');
    }
}
