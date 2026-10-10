import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { Agenda, AgendaClinique, AgendaRendezVous } from '@/types/agenda';

/** Grille de 07:00 à 21:00, 64 px par heure. */
const START = 7 * 60;
const END = 21 * 60;
const PX_PER_MINUTE = 64 / 60;
const HOURS = Array.from({ length: (END - START) / 60 + 1 }, (_, i) => 7 + i);
const HATCH =
    'repeating-linear-gradient(135deg, var(--muted) 0 6px, transparent 6px 12px)';

/** Les instants arrivent en ISO avec le décalage de Tunis : date et heure se lisent directement. */
const dateOf = (iso: string) => iso.slice(0, 10);
const minutesOf = (iso: string) =>
    Number(iso.slice(11, 13)) * 60 + Number(iso.slice(14, 16));
const hhmm = (iso: string) => iso.slice(11, 16);

function addDays(date: string, days: number): string {
    const d = new Date(`${date}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);

    return d.toISOString().slice(0, 10);
}

function formatDay(date: string, style: 'short' | 'long'): string {
    return new Intl.DateTimeFormat('fr-FR', {
        weekday: style,
        day: 'numeric',
        month: style === 'long' ? 'long' : undefined,
        timeZone: 'UTC',
    }).format(new Date(`${date}T12:00:00Z`));
}

function periodTitle(agenda: Agenda): string {
    const long = new Intl.DateTimeFormat('fr-FR', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });
    const debut = new Date(`${agenda.debut}T12:00:00Z`);

    if (agenda.vue === 'jour') {
        return formatDay(agenda.debut, 'long');
    }

    const fin = new Date(`${addDays(agenda.fin, -1)}T12:00:00Z`);

    return `Semaine du ${long.format(debut)} au ${long.format(fin)}`;
}

/** Bloc positionné dans une colonne de jour, borné à la plage affichée. */
function blockStyle(debut: number, fin: number) {
    const top = Math.max(debut, START) - START;
    const bottom = Math.min(fin, END) - START;

    return {
        top: top * PX_PER_MINUTE,
        height: Math.max(bottom - top, 0) * PX_PER_MINUTE,
    };
}

type Props = {
    agenda: Agenda;
    /** Construit l'adresse d'une autre période (même page, autre date ou autre vue). */
    hrefFor: (query: { vue: string; date: string }) => string;
    today: string;
    /** Adresse du détail d'un rendez-vous (praticien seulement) ; sans elle, les blocs ne sont pas cliquables. */
    hrefRendezVous?: (id: number) => string;
};

export default function AgendaView({
    agenda,
    hrefFor,
    today,
    hrefRendezVous,
}: Props) {
    const [masquees, setMasquees] = useState<number[]>([]);
    const cliniques = new Map<number, AgendaClinique>(
        agenda.cliniques.map((c) => [c.id, c]),
    );
    const jours = Array.from(
        { length: agenda.vue === 'jour' ? 1 : 7 },
        (_, i) => addDays(agenda.debut, i),
    );
    const visibles = agenda.creneaux.filter(
        (c) => !masquees.includes(c.cliniqueId),
    );
    const rendezVous = agenda.rendezVous.filter(
        (r) => !masquees.includes(r.cliniqueId),
    );

    const toggle = (id: number) =>
        setMasquees((current) =>
            current.includes(id)
                ? current.filter((c) => c !== id)
                : [...current, id],
        );

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-3">
                <div className="flex items-center gap-1">
                    <Button
                        variant="outline"
                        size="icon"
                        asChild={agenda.precedent !== null}
                        disabled={agenda.precedent === null}
                        aria-label="Période précédente"
                    >
                        {agenda.precedent !== null ? (
                            <Link
                                href={hrefFor({
                                    vue: agenda.vue,
                                    date: agenda.precedent,
                                })}
                                preserveState
                            >
                                <ChevronLeft />
                            </Link>
                        ) : (
                            <ChevronLeft />
                        )}
                    </Button>
                    <Button
                        variant="outline"
                        size="icon"
                        asChild={agenda.suivant !== null}
                        disabled={agenda.suivant === null}
                        aria-label="Période suivante"
                    >
                        {agenda.suivant !== null ? (
                            <Link
                                href={hrefFor({
                                    vue: agenda.vue,
                                    date: agenda.suivant,
                                })}
                                preserveState
                            >
                                <ChevronRight />
                            </Link>
                        ) : (
                            <ChevronRight />
                        )}
                    </Button>
                    <Button variant="outline" asChild>
                        <Link
                            href={hrefFor({ vue: agenda.vue, date: today })}
                            preserveState
                        >
                            Aujourd’hui
                        </Link>
                    </Button>
                </div>
                <h2 className="flex-1 text-lg font-semibold first-letter:uppercase">
                    {periodTitle(agenda)}
                </h2>
                <div
                    role="group"
                    aria-label="Affichage"
                    className="inline-flex rounded-md border p-0.5"
                >
                    {(['semaine', 'jour'] as const).map((vue) => (
                        <Link
                            key={vue}
                            href={hrefFor({
                                vue,
                                date:
                                    vue === 'jour' &&
                                    agenda.vue === 'semaine' &&
                                    jours.includes(today)
                                        ? today
                                        : agenda.debut,
                            })}
                            preserveState
                            aria-current={
                                agenda.vue === vue ? 'page' : undefined
                            }
                            className={cn(
                                'rounded px-3 py-1 text-sm',
                                agenda.vue === vue
                                    ? 'bg-primary text-primary-foreground'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {vue === 'semaine' ? 'Semaine' : 'Jour'}
                        </Link>
                    ))}
                </div>
            </div>

            <div
                className="flex flex-wrap items-center gap-2"
                role="group"
                aria-label="Filtrer par clinique"
            >
                {agenda.cliniques.map((clinique) => {
                    const active = !masquees.includes(clinique.id);

                    return (
                        <button
                            key={clinique.id}
                            type="button"
                            aria-pressed={active}
                            onClick={() => toggle(clinique.id)}
                            className={cn(
                                'inline-flex items-center gap-2 rounded-full border px-3 py-1 text-sm transition-opacity',
                                !active && 'opacity-50',
                            )}
                        >
                            <span
                                aria-hidden
                                className="size-2.5 rounded-full"
                                style={{ backgroundColor: clinique.couleur }}
                            />
                            {clinique.nom}
                        </button>
                    );
                })}
                <p className="ml-auto text-sm text-muted-foreground">
                    {visibles.length}{' '}
                    {visibles.length > 1 ? 'créneaux libres' : 'créneau libre'}
                    {' · '}
                    {rendezVous.length} rendez-vous
                </p>
            </div>

            <div className="overflow-x-auto rounded-lg border">
                <div
                    className={cn(
                        'grid',
                        agenda.vue === 'semaine' ? 'min-w-[760px]' : 'min-w-0',
                    )}
                    style={{
                        gridTemplateColumns: `3.5rem repeat(${jours.length}, minmax(0, 1fr))`,
                    }}
                >
                    <div className="border-b" />
                    {jours.map((jour) => {
                        const fermetures = agenda.fermetures.filter(
                            (f) => f.date === jour,
                        );

                        return (
                            <div
                                key={jour}
                                className={cn(
                                    'border-b border-l px-2 py-2 text-sm',
                                    jour === today && 'bg-accent',
                                )}
                            >
                                <p className="font-medium first-letter:uppercase">
                                    {formatDay(
                                        jour,
                                        agenda.vue === 'jour'
                                            ? 'long'
                                            : 'short',
                                    )}
                                </p>
                                {fermetures.length > 0 && (
                                    <p className="truncate text-xs text-muted-foreground">
                                        {fermetures[0].libelle}
                                    </p>
                                )}
                            </div>
                        );
                    })}

                    <div
                        className="relative"
                        style={{ height: (END - START) * PX_PER_MINUTE }}
                    >
                        {HOURS.map((heure) => (
                            <span
                                key={heure}
                                className="absolute right-2 -translate-y-1/2 text-xs text-muted-foreground tabular-nums first:translate-y-0"
                                style={{
                                    top: (heure * 60 - START) * PX_PER_MINUTE,
                                }}
                            >
                                {String(heure).padStart(2, '0')}:00
                            </span>
                        ))}
                    </div>

                    {jours.map((jour) => (
                        <DayColumn
                            key={jour}
                            jour={jour}
                            agenda={agenda}
                            creneaux={visibles.filter(
                                (c) => dateOf(c.debut) === jour,
                            )}
                            rendezVous={rendezVous.filter(
                                (r) => dateOf(r.debut) === jour,
                            )}
                            cliniques={cliniques}
                            hrefRendezVous={hrefRendezVous}
                        />
                    ))}
                </div>
            </div>
        </div>
    );
}

function DayColumn({
    jour,
    agenda,
    creneaux,
    rendezVous,
    cliniques,
    hrefRendezVous,
}: {
    jour: string;
    agenda: Agenda;
    creneaux: Agenda['creneaux'];
    rendezVous: AgendaRendezVous[];
    cliniques: Map<number, AgendaClinique>;
    hrefRendezVous?: (id: number) => string;
}) {
    const fermetures = agenda.fermetures.filter((f) => f.date === jour);
    const absences = agenda.absences.filter(
        (a) => dateOf(a.debut) <= jour && dateOf(a.fin) >= jour,
    );

    return (
        <div
            className="relative border-l"
            style={{
                height: (END - START) * PX_PER_MINUTE,
                backgroundImage:
                    'repeating-linear-gradient(to bottom, var(--border) 0 1px, transparent 1px 64px)',
            }}
        >
            {fermetures.length > 0 && (
                <div
                    className="absolute inset-0 flex items-start justify-center pt-3"
                    style={{ backgroundImage: HATCH }}
                >
                    <span className="rounded bg-background/90 px-2 py-0.5 text-xs font-medium">
                        {fermetures
                            .map(
                                (f) =>
                                    `${cliniques.get(f.cliniqueId)?.nom} fermée`,
                            )
                            .join(', ')}
                    </span>
                </div>
            )}

            {absences.map((absence) => {
                const debut =
                    dateOf(absence.debut) < jour
                        ? START
                        : minutesOf(absence.debut);
                const fin =
                    dateOf(absence.fin) > jour ? END : minutesOf(absence.fin);
                if (fin <= START || debut >= END) {
                    return null;
                }

                return (
                    <div
                        key={absence.debut}
                        className="absolute inset-x-0 flex items-start justify-center pt-1"
                        style={{
                            ...blockStyle(debut, fin),
                            backgroundImage: HATCH,
                        }}
                    >
                        <span className="rounded bg-background/90 px-2 py-0.5 text-xs font-medium">
                            Indisponible
                            {absence.cliniqueId !== null &&
                                ` à ${cliniques.get(absence.cliniqueId)?.nom}`}
                        </span>
                    </div>
                );
            })}

            {creneaux.map((creneau) => {
                const clinique = cliniques.get(creneau.cliniqueId);
                const label = `Créneau libre, ${formatDay(jour, 'long')}, ${hhmm(creneau.debut)} à ${hhmm(creneau.fin)}, ${clinique?.nom}`;

                return (
                    <div
                        key={creneau.debut}
                        role="img"
                        aria-label={label}
                        title={label}
                        className="absolute inset-x-1 overflow-hidden rounded-sm border-l-4 px-1.5 text-[11px] leading-[19px]"
                        style={{
                            ...blockStyle(
                                minutesOf(creneau.debut),
                                minutesOf(creneau.fin),
                            ),
                            borderLeftColor: clinique?.couleur,
                            backgroundColor: `${clinique?.couleur}22`,
                        }}
                    >
                        <span className="font-medium tabular-nums">
                            {hhmm(creneau.debut)}
                        </span>{' '}
                        <span className="text-muted-foreground">
                            {clinique?.nom}
                        </span>
                    </div>
                );
            })}

            {rendezVous.map((rdv) => {
                const clinique = cliniques.get(rdv.cliniqueId);
                const nonHonore = rdv.statut === 'non_honore';
                const label = `Rendez-vous${nonHonore ? ' non honoré' : ''}, ${formatDay(jour, 'long')}, ${hhmm(rdv.debut)} à ${hhmm(rdv.fin)}, ${rdv.patientNom}, ${clinique?.nom}`;
                const className = cn(
                    'absolute inset-x-1 overflow-hidden rounded-sm px-1.5 text-[11px] leading-[19px] font-medium text-white',
                    nonHonore && 'line-through opacity-60',
                    hrefRendezVous &&
                        'hover:ring-2 hover:ring-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                );
                const style = {
                    ...blockStyle(minutesOf(rdv.debut), minutesOf(rdv.fin)),
                    backgroundColor: clinique?.couleur,
                };
                const contenu = (
                    <>
                        <span className="tabular-nums">{hhmm(rdv.debut)}</span>{' '}
                        {rdv.patientNom}
                    </>
                );

                return hrefRendezVous ? (
                    <Link
                        key={rdv.id}
                        href={hrefRendezVous(rdv.id)}
                        aria-label={label}
                        title={label}
                        className={className}
                        style={style}
                    >
                        {contenu}
                    </Link>
                ) : (
                    <div
                        key={rdv.id}
                        role="img"
                        aria-label={label}
                        title={label}
                        className={className}
                        style={style}
                    >
                        {contenu}
                    </div>
                );
            })}
        </div>
    );
}
