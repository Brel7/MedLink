import { Head, Link } from '@inertiajs/react';
import ReferentielLayout from '@/components/medlink/referentiel-layout';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import { edit, index } from '@/routes/administratif/referentiel/praticiens';

type Props = {
    praticiens: {
        userId: number;
        nom: string;
        specialite: string | null;
        cliniques: string[];
        aCompleter: boolean;
    }[];
    cliniques: { id: number; nom: string }[];
    filtre: number | null;
};

/** « Tunis, Sousse et Sfax » */
function listeFr(noms: string[]): string {
    return noms.length < 2
        ? (noms[0] ?? '')
        : `${noms.slice(0, -1).join(', ')} et ${noms[noms.length - 1]}`;
}

export default function PraticiensIndex({
    praticiens,
    cliniques,
    filtre,
}: Props) {
    const filtres = [{ id: null, nom: 'Toutes' }, ...cliniques];

    return (
        <>
            <Head title="Praticiens" />
            <ReferentielLayout current="praticiens">
                <nav aria-label="Filtrer par clinique">
                    <ul className="flex flex-wrap gap-2">
                        {filtres.map((clinique) => (
                            <li key={clinique.id ?? 'toutes'}>
                                <Link
                                    href={index({
                                        query: clinique.id
                                            ? { clinique: clinique.id }
                                            : {},
                                    })}
                                    aria-current={
                                        clinique.id === filtre
                                            ? 'page'
                                            : undefined
                                    }
                                    className={cn(
                                        'inline-block rounded-full border px-3 py-1 text-sm',
                                        clinique.id === filtre
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'hover:bg-accent',
                                    )}
                                >
                                    {clinique.nom}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>

                {praticiens.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aucun praticien n’exerce dans cette clinique.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {praticiens.map((praticien) => (
                            <li
                                key={praticien.userId}
                                className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">
                                        {praticien.nom}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {praticien.aCompleter
                                            ? 'Fiche à compléter : spécialité et cliniques'
                                            : `${praticien.specialite} à ${listeFr(praticien.cliniques)}`}
                                    </p>
                                </div>
                                {praticien.aCompleter && (
                                    <Badge variant="secondary">
                                        À compléter
                                    </Badge>
                                )}
                                <Link
                                    href={edit(praticien.userId)}
                                    className="text-sm font-medium text-link underline-offset-4 hover:underline"
                                >
                                    {praticien.aCompleter
                                        ? 'Compléter la fiche'
                                        : 'Modifier'}
                                    <span className="sr-only">
                                        {' '}
                                        de {praticien.nom}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </ReferentielLayout>
        </>
    );
}
