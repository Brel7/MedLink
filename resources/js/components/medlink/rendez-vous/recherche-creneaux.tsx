import { router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatLongDate } from '@/lib/dates';
import type {
    Creneau,
    FiltresCreneaux,
    SemaineCreneaux,
} from '@/types/rendez-vous';

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

type Query = Partial<Record<keyof FiltresCreneaux, string | number>>;

type Props = {
    semaine: SemaineCreneaux;
    /** Adresse de la recherche pour d'autres filtres (même page). */
    hrefFor: (query: Query) => string;
    onChoisir: (creneau: Creneau) => void;
    /** Filtres masqués : par exemple le praticien, imposé lors d'un report. */
    masquer?: (keyof FiltresCreneaux)[];
};

function heure(iso: string): string {
    return iso.slice(11, 16);
}

/** Filtres, navigation par semaine et créneaux libres groupés par jour puis par praticien (PAT-04). */
export default function RechercheCreneaux({
    semaine,
    hrefFor,
    onChoisir,
    masquer = [],
}: Props) {
    const { filtres, options, jours, precedent, suivant } = semaine;
    const praticiens = options.praticiens.filter(
        (p) =>
            (filtres.specialite === null ||
                p.specialiteId === filtres.specialite) &&
            (filtres.clinique === null ||
                p.cliniqueIds.includes(filtres.clinique)),
    );

    const aller = (changes: Query) => {
        const query: Query = { date: filtres.date };

        (['specialite', 'clinique', 'praticien'] as const).forEach((cle) => {
            if (filtres[cle] !== null && !masquer.includes(cle)) {
                query[cle] = filtres[cle];
            }
        });

        Object.entries(changes).forEach(([cle, valeur]) => {
            if (valeur === '' || valeur === undefined) {
                delete query[cle as keyof Query];
            } else {
                query[cle as keyof Query] = valeur;
            }
        });

        router.get(hrefFor(query), {}, { preserveScroll: true });
    };

    const total = jours.reduce((n, jour) => n + jour.creneaux.length, 0);

    return (
        <div className="space-y-6">
            <div className="grid gap-4 rounded-lg border p-4 sm:grid-cols-2 lg:grid-cols-4">
                {!masquer.includes('specialite') && (
                    <div className="grid gap-2">
                        <Label htmlFor="filtre-specialite">Spécialité</Label>
                        <select
                            id="filtre-specialite"
                            className={selectClass}
                            value={filtres.specialite ?? ''}
                            onChange={(e) =>
                                aller({
                                    specialite: e.target.value,
                                    praticien: '',
                                })
                            }
                        >
                            <option value="">Toutes</option>
                            {options.specialites.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.libelle}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
                {!masquer.includes('clinique') && (
                    <div className="grid gap-2">
                        <Label htmlFor="filtre-clinique">Clinique</Label>
                        <select
                            id="filtre-clinique"
                            className={selectClass}
                            value={filtres.clinique ?? ''}
                            onChange={(e) =>
                                aller({ clinique: e.target.value })
                            }
                        >
                            <option value="">Toutes</option>
                            {options.cliniques.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.nom}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
                {!masquer.includes('praticien') && (
                    <div className="grid gap-2">
                        <Label htmlFor="filtre-praticien">Praticien</Label>
                        <select
                            id="filtre-praticien"
                            className={selectClass}
                            value={filtres.praticien ?? ''}
                            onChange={(e) =>
                                aller({ praticien: e.target.value })
                            }
                        >
                            <option value="">Tous</option>
                            {praticiens.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.nom}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
                <div className="grid gap-2">
                    <Label htmlFor="filtre-date">À partir du</Label>
                    <input
                        id="filtre-date"
                        type="date"
                        className={selectClass}
                        value={filtres.date}
                        onChange={(e) =>
                            e.target.value && aller({ date: e.target.value })
                        }
                    />
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-muted-foreground" role="status">
                    {total === 0
                        ? 'Aucun créneau libre cette semaine avec ces critères.'
                        : `${total} créneau${total > 1 ? 'x' : ''} libre${total > 1 ? 's' : ''} du ${formatLongDate(filtres.date)} au ${formatLongDate(jours[jours.length - 1].date)}`}
                </p>
                <div className="flex gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={precedent === null}
                        onClick={() => precedent && aller({ date: precedent })}
                    >
                        <ChevronLeft /> Semaine précédente
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={suivant === null}
                        onClick={() => suivant && aller({ date: suivant })}
                    >
                        Semaine suivante <ChevronRight />
                    </Button>
                </div>
            </div>

            <div className="space-y-4">
                {jours
                    .filter((jour) => jour.creneaux.length > 0)
                    .map((jour) => {
                        const parPraticien = new Map<string, Creneau[]>();

                        jour.creneaux.forEach((c) => {
                            const cle = `${c.praticienId}-${c.cliniqueId}`;
                            parPraticien.set(cle, [
                                ...(parPraticien.get(cle) ?? []),
                                c,
                            ]);
                        });

                        return (
                            <section
                                key={jour.date}
                                className="rounded-lg border"
                                aria-label={formatLongDate(jour.date)}
                            >
                                <h2 className="border-b bg-muted/40 px-4 py-2 text-sm font-semibold first-letter:uppercase">
                                    {formatLongDate(jour.date)}
                                </h2>
                                <div className="divide-y">
                                    {[...parPraticien.values()].map(
                                        (creneaux) => {
                                            const premier = creneaux[0];

                                            return (
                                                <div
                                                    key={`${premier.praticienId}-${premier.cliniqueId}`}
                                                    className="grid gap-3 px-4 py-3 md:grid-cols-[16rem_1fr]"
                                                >
                                                    <div className="text-sm">
                                                        <p className="font-medium">
                                                            {
                                                                premier.praticienNom
                                                            }
                                                        </p>
                                                        <p className="text-muted-foreground">
                                                            {premier.specialite}
                                                            {' · '}
                                                            <span
                                                                className="mr-1 inline-block size-2 rounded-full"
                                                                style={{
                                                                    backgroundColor:
                                                                        premier.couleur,
                                                                }}
                                                                aria-hidden
                                                            />
                                                            {
                                                                premier.cliniqueNom
                                                            }
                                                        </p>
                                                    </div>
                                                    <div className="flex flex-wrap gap-2">
                                                        {creneaux.map((c) => (
                                                            <Button
                                                                key={c.debut}
                                                                variant="outline"
                                                                size="sm"
                                                                className="tabular-nums"
                                                                style={{
                                                                    borderLeft: `3px solid ${c.couleur}`,
                                                                }}
                                                                aria-label={`${heure(c.debut)} avec ${c.praticienNom}, clinique ${c.cliniqueNom}`}
                                                                onClick={() =>
                                                                    onChoisir(c)
                                                                }
                                                            >
                                                                {heure(c.debut)}
                                                            </Button>
                                                        ))}
                                                    </div>
                                                </div>
                                            );
                                        },
                                    )}
                                </div>
                            </section>
                        );
                    })}
            </div>
        </div>
    );
}
