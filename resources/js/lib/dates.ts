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
