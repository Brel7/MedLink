import { usePage } from '@inertiajs/react';
import { Wrench } from 'lucide-react';
import { AGENDA_TIMEZONE } from '@/lib/dates';

type Maintenance = { debut: string; fin: string; message: string };

const formatDate = new Intl.DateTimeFormat('fr-FR', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: AGENDA_TIMEZONE,
});

const formatHeure = new Intl.DateTimeFormat('fr-FR', {
    hour: '2-digit',
    minute: '2-digit',
    timeZone: AGENDA_TIMEZONE,
});

/**
 * « Maintenance prévue le 22 octobre 2026 de 23:30 à 01:00 : message », en heure de Tunis.
 * Si la fin tombe un autre jour que le début, la date de fin est précisée après l'heure.
 */
export function texteMaintenance({ debut, fin, message }: Maintenance): string {
    const dateDebut = formatDate.format(new Date(debut));
    const dateFin = formatDate.format(new Date(fin));
    const heureFin =
        dateFin === dateDebut
            ? formatHeure.format(new Date(fin))
            : `${formatHeure.format(new Date(fin))} (le ${dateFin})`;

    return `Maintenance prévue le ${dateDebut} de ${formatHeure.format(new Date(debut))} à ${heureFin} : ${message}`;
}

/**
 * Bandeau de maintenance (SEC-09) : affiché à tous, page de connexion comprise, de l'annonce à la fin.
 * Le message est du texte brut rendu par React, qui l'échappe : aucun HTML du message n'est interprété.
 */
export default function BandeauMaintenance() {
    const { maintenance } = usePage().props;

    if (!maintenance) {
        return null;
    }

    return (
        <div
            role="status"
            className="flex items-start gap-3 bg-panel px-4 py-2 text-sm text-panel-foreground"
        >
            <Wrench aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            <p className="min-w-0 break-words">
                {texteMaintenance(maintenance)}
            </p>
        </div>
    );
}
