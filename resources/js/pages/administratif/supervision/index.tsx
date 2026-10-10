import { Form, Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { exportMethod, index } from '@/routes/administratif/supervision';

type Comptes = {
    pris: number;
    honores: number;
    annules: number;
    reportes: number;
    non_honores: number;
    creneaux_ouverts: number;
    creneaux_reserves: number;
    taux_remplissage: number | null;
    taux_non_honores: number | null;
};

type Semaine = Comptes & { semaine: string };
type Specialite = Comptes & { specialite: string };

type Props = {
    filtres: { du: string; au: string; clinique: number | null };
    cliniques: { id: number; nom: string }[];
    indicateurs: Comptes & {
        par_semaine: Semaine[];
        par_specialite: Specialite[];
    };
};

const pourcentage = new Intl.NumberFormat('fr-FR', {
    style: 'percent',
    maximumFractionDigits: 1,
});
const nombre = new Intl.NumberFormat('fr-FR');
const jourMois = new Intl.DateTimeFormat('fr-FR', {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
});

function taux(valeur: number | null): string {
    return valeur === null ? 'Sans objet' : pourcentage.format(valeur);
}

/** Lundi de la semaine (date de Tunis, au format AAAA-MM-JJ) lu comme une date civile, sans décalage de fuseau. */
function etiquetteSemaine(semaine: string): string {
    return jourMois.format(new Date(`${semaine}T00:00:00Z`));
}

const LARGEUR = 640;
const HAUTEUR = 220;
const MARGE = { haut: 16, droite: 16, bas: 36, gauche: 44 };

type Point = {
    etiquette: string;
    court: string;
    valeur: number | null;
    texte: string;
};

/** Graphique SVG simple (barres ou courbe) : une seule série, axes discrets, valeurs lisibles dans le tableau voisin. */
function Graphique({
    id,
    titre,
    description,
    points,
    type,
    formatAxe,
    maximumMin,
}: {
    id: string;
    titre: string;
    description: string;
    points: Point[];
    type: 'barres' | 'courbe';
    formatAxe: (valeur: number) => string;
    maximumMin: number;
}) {
    const maximum = Math.max(
        maximumMin,
        ...points.map((point) => point.valeur ?? 0),
    );
    const largeurUtile = LARGEUR - MARGE.gauche - MARGE.droite;
    const hauteurUtile = HAUTEUR - MARGE.haut - MARGE.bas;
    const pas = largeurUtile / Math.max(points.length, 1);
    const x = (i: number) => MARGE.gauche + pas * i + pas / 2;
    const y = (valeur: number) =>
        MARGE.haut + hauteurUtile * (1 - valeur / maximum);
    const graduations = [0, 0.5, 1].map((part) => maximum * part);
    // Une étiquette sur deux ou plus quand les semaines sont nombreuses : jamais de chevauchement.
    const saut = Math.ceil(points.length / 10);
    const segments: string[] = [];
    let courant = '';
    points.forEach((point, i) => {
        if (point.valeur === null) {
            if (courant) segments.push(courant);
            courant = '';
        } else {
            courant += `${courant ? 'L' : 'M'}${x(i)},${y(point.valeur)}`;
        }
    });
    if (courant) segments.push(courant);

    return (
        <figure className="rounded-lg border p-4">
            <figcaption className="mb-2">
                <p className="font-medium">{titre}</p>
                <p className="text-sm text-muted-foreground">{description}</p>
            </figcaption>
            <svg
                viewBox={`0 0 ${LARGEUR} ${HAUTEUR}`}
                role="img"
                aria-labelledby={`${id}-titre ${id}-desc`}
                className="h-auto w-full"
            >
                <title id={`${id}-titre`}>{titre}</title>
                <desc id={`${id}-desc`}>
                    {points
                        .map((point) => `${point.etiquette} : ${point.texte}`)
                        .join(' ; ')}
                </desc>
                {graduations.map((graduation) => (
                    <g key={graduation}>
                        <line
                            x1={MARGE.gauche}
                            x2={LARGEUR - MARGE.droite}
                            y1={y(graduation)}
                            y2={y(graduation)}
                            className="stroke-border"
                            strokeWidth={1}
                        />
                        <text
                            x={MARGE.gauche - 6}
                            y={y(graduation)}
                            textAnchor="end"
                            dominantBaseline="middle"
                            className="fill-muted-foreground text-[11px]"
                        >
                            {formatAxe(graduation)}
                        </text>
                    </g>
                ))}
                {type === 'barres' &&
                    points.map((point, i) => {
                        const hauteur =
                            hauteurUtile - (y(point.valeur ?? 0) - MARGE.haut);
                        const largeur = Math.min(pas * 0.6, 40);
                        return (
                            <rect
                                key={point.etiquette}
                                x={x(i) - largeur / 2}
                                y={y(point.valeur ?? 0)}
                                width={largeur}
                                height={Math.max(hauteur, 0)}
                                rx={3}
                                className="fill-primary"
                            >
                                <title>{`${point.etiquette} : ${point.texte}`}</title>
                            </rect>
                        );
                    })}
                {type === 'courbe' && (
                    <>
                        {segments.map((segment) => (
                            <path
                                key={segment}
                                d={segment}
                                fill="none"
                                className="stroke-primary"
                                strokeWidth={2}
                            />
                        ))}
                        {points.map(
                            (point, i) =>
                                point.valeur !== null && (
                                    <circle
                                        key={point.etiquette}
                                        cx={x(i)}
                                        cy={y(point.valeur)}
                                        r={4}
                                        className="fill-primary stroke-background"
                                        strokeWidth={2}
                                    >
                                        <title>{`${point.etiquette} : ${point.texte}`}</title>
                                    </circle>
                                ),
                        )}
                    </>
                )}
                {points.map(
                    (point, i) =>
                        i % saut === 0 && (
                            <text
                                key={point.etiquette}
                                x={x(i)}
                                y={HAUTEUR - MARGE.bas + 18}
                                textAnchor="middle"
                                className="fill-muted-foreground text-[11px]"
                            >
                                {point.court}
                            </text>
                        ),
                )}
            </svg>
        </figure>
    );
}

function Indicateur({ libelle, valeur }: { libelle: string; valeur: string }) {
    return (
        <div className="rounded-lg border p-4">
            <dt className="text-sm text-muted-foreground">{libelle}</dt>
            <dd className="mt-1 text-2xl font-semibold tabular-nums">
                {valeur}
            </dd>
        </div>
    );
}

function LigneTableau({
    libelle,
    comptes,
}: {
    libelle: string;
    comptes: Comptes;
}) {
    return (
        <tr className="border-t">
            <th scope="row" className="py-2 pr-4 text-left font-medium">
                {libelle}
            </th>
            <td className="px-2 text-right tabular-nums">{comptes.pris}</td>
            <td className="px-2 text-right tabular-nums">{comptes.honores}</td>
            <td className="px-2 text-right tabular-nums">{comptes.annules}</td>
            <td className="px-2 text-right tabular-nums">{comptes.reportes}</td>
            <td className="px-2 text-right tabular-nums">
                {comptes.non_honores}
            </td>
            <td className="px-2 text-right tabular-nums">
                {comptes.creneaux_ouverts}
            </td>
            <td className="px-2 text-right tabular-nums">
                {comptes.creneaux_reserves}
            </td>
            <td className="px-2 text-right tabular-nums">
                {taux(comptes.taux_remplissage)}
            </td>
        </tr>
    );
}

function Tableau({
    legende,
    premiereColonne,
    lignes,
}: {
    legende: string;
    premiereColonne: string;
    lignes: { libelle: string; comptes: Comptes }[];
}) {
    return (
        <div className="overflow-x-auto rounded-lg border p-4">
            <table className="w-full min-w-[40rem] text-sm">
                <caption className="mb-2 text-left font-medium">
                    {legende}
                </caption>
                <thead className="text-muted-foreground">
                    <tr>
                        <th scope="col" className="pr-4 text-left font-normal">
                            {premiereColonne}
                        </th>
                        {[
                            'Pris',
                            'Honorés',
                            'Annulés',
                            'Reportés',
                            'Non honorés',
                            'Créneaux ouverts',
                            'Créneaux réservés',
                            'Remplissage',
                        ].map((colonne) => (
                            <th
                                key={colonne}
                                scope="col"
                                className="px-2 text-right font-normal"
                            >
                                {colonne}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {lignes.map((ligne) => (
                        <LigneTableau
                            key={ligne.libelle}
                            libelle={ligne.libelle}
                            comptes={ligne.comptes}
                        />
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** Supervision (ADM-05) : indicateurs d’activité par clinique et par période, sans nom ni contenu médical. */
export default function SupervisionIndex({
    filtres,
    cliniques,
    indicateurs,
}: Props) {
    const semaines = indicateurs.par_semaine;

    return (
        <>
            <Head title="Supervision" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Supervision"
                    description="Activité des cliniques sur la période choisie (dates de Tunis). Aucun nom ni contenu médical n’est affiché."
                />

                <Form
                    {...index.form()}
                    className="flex flex-wrap items-end gap-4"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="du">Du</Label>
                        <Input
                            id="du"
                            name="du"
                            type="date"
                            defaultValue={filtres.du}
                            required
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="au">Au (inclus)</Label>
                        <Input
                            id="au"
                            name="au"
                            type="date"
                            defaultValue={filtres.au}
                            required
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="clinique">Clinique</Label>
                        <select
                            id="clinique"
                            name="clinique"
                            defaultValue={filtres.clinique ?? ''}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">Toutes</option>
                            {cliniques.map((clinique) => (
                                <option key={clinique.id} value={clinique.id}>
                                    {clinique.nom}
                                </option>
                            ))}
                        </select>
                    </div>
                    <Button variant="outline">Afficher</Button>
                </Form>
                <p className="text-sm text-muted-foreground">
                    La période ne peut pas dépasser un an. Les créneaux ouverts
                    d’une période passée sont calculés avec les disponibilités
                    actuelles : un horaire modifié depuis fausse le taux de
                    remplissage.
                </p>

                {/* Téléchargement : navigation ordinaire (GET), pas une visite Inertia. */}
                <form
                    method="get"
                    action={exportMethod.url()}
                    className="flex flex-wrap items-end gap-4 rounded-lg border p-4"
                >
                    <input type="hidden" name="du" value={filtres.du} />
                    <input type="hidden" name="au" value={filtres.au} />
                    {filtres.clinique !== null && (
                        <input
                            type="hidden"
                            name="clinique"
                            value={filtres.clinique}
                        />
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="grain">Export CSV par</Label>
                        <select
                            id="grain"
                            name="grain"
                            defaultValue="semaine"
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="semaine">Semaine</option>
                            <option value="mois">Mois</option>
                        </select>
                    </div>
                    <Button variant="outline">Exporter en CSV</Button>
                    <p className="basis-full text-sm text-muted-foreground">
                        Une ligne par clinique, spécialité et période, sans
                        aucun total. Les lignes qui concernent moins de 5
                        patients sont retirées ; le pied du fichier indique
                        combien.
                    </p>
                </form>

                <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Indicateur
                        libelle="Rendez-vous pris"
                        valeur={nombre.format(indicateurs.pris)}
                    />
                    <Indicateur
                        libelle="Honorés"
                        valeur={nombre.format(indicateurs.honores)}
                    />
                    <Indicateur
                        libelle="Annulés"
                        valeur={nombre.format(indicateurs.annules)}
                    />
                    <Indicateur
                        libelle="Reportés"
                        valeur={nombre.format(indicateurs.reportes)}
                    />
                    <Indicateur
                        libelle="Non honorés"
                        valeur={nombre.format(indicateurs.non_honores)}
                    />
                    <Indicateur
                        libelle="Taux de non-honorés"
                        valeur={taux(indicateurs.taux_non_honores)}
                    />
                    <Indicateur
                        libelle="Créneaux ouverts"
                        valeur={nombre.format(indicateurs.creneaux_ouverts)}
                    />
                    <Indicateur
                        libelle="Créneaux réservés"
                        valeur={nombre.format(indicateurs.creneaux_reserves)}
                    />
                    <Indicateur
                        libelle="Taux de remplissage"
                        valeur={taux(indicateurs.taux_remplissage)}
                    />
                </dl>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Graphique
                        id="graphique-pris"
                        titre="Rendez-vous pris par semaine"
                        description="Semaines du lundi au dimanche, à l’heure de Tunis."
                        type="barres"
                        maximumMin={1}
                        formatAxe={(valeur) =>
                            nombre.format(Math.round(valeur))
                        }
                        points={semaines.map((semaine) => ({
                            etiquette: `Semaine du ${etiquetteSemaine(semaine.semaine)}`,
                            court: etiquetteSemaine(semaine.semaine),
                            valeur: semaine.pris,
                            texte: `${semaine.pris} rendez-vous`,
                        }))}
                    />
                    <Graphique
                        id="graphique-remplissage"
                        titre="Taux de remplissage par semaine"
                        description="Créneaux réservés sur créneaux ouverts ; interrompu quand aucun créneau n’est ouvert."
                        type="courbe"
                        maximumMin={1}
                        formatAxe={(valeur) => pourcentage.format(valeur)}
                        points={semaines.map((semaine) => ({
                            etiquette: `Semaine du ${etiquetteSemaine(semaine.semaine)}`,
                            court: etiquetteSemaine(semaine.semaine),
                            valeur: semaine.taux_remplissage,
                            texte: taux(semaine.taux_remplissage),
                        }))}
                    />
                </div>

                <Tableau
                    legende="Détail par semaine"
                    premiereColonne="Semaine du lundi"
                    lignes={semaines.map((semaine) => ({
                        libelle: etiquetteSemaine(semaine.semaine),
                        comptes: semaine,
                    }))}
                />

                {indicateurs.par_specialite.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aucune activité ni créneau ouvert sur cette période.
                    </p>
                ) : (
                    <Tableau
                        legende="Répartition par spécialité"
                        premiereColonne="Spécialité"
                        lignes={indicateurs.par_specialite.map((ligne) => ({
                            libelle: ligne.specialite,
                            comptes: ligne,
                        }))}
                    />
                )}
            </div>
        </>
    );
}
