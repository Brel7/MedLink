/** Fuseau de l'agenda : toutes les heures affichées sont celles de Tunis. */
export const AGENDA_TIMEZONE = 'Africa/Tunis';

/** « jeudi 15 octobre 2026 » à partir d'une date Y-m-d (sans décalage de fuseau). */
export function formatLongDate(date: string): string {
    return new Intl.DateTimeFormat('fr-FR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${date}T12:00:00Z`));
}

/** Date du jour à Tunis, au format Y-m-d. */
export function todayInTunis(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: AGENDA_TIMEZONE,
    }).format(new Date());
}

/** « lundi 20 octobre, 08:00 » à partir d'un instant ISO, en heure de Tunis. */
export function formatMoment(iso: string): string {
    return new Intl.DateTimeFormat('fr-FR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: AGENDA_TIMEZONE,
    }).format(new Date(iso));
}
