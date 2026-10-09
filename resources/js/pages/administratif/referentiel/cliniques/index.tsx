import { Head, Link } from '@inertiajs/react';
import ReferentielLayout from '@/components/medlink/referentiel-layout';
import { Badge } from '@/components/ui/badge';
import { edit } from '@/routes/administratif/referentiel/cliniques';

type Clinique = {
    id: number;
    nom: string;
    ville: string;
    adresse: string | null;
    couleur: string;
    active: boolean;
    praticiens: number;
};

export default function CliniquesIndex({
    cliniques,
}: {
    cliniques: Clinique[];
}) {
    return (
        <>
            <Head title="Cliniques" />
            <ReferentielLayout current="cliniques">
                <ul className="divide-y rounded-lg border">
                    {cliniques.map((clinique) => (
                        <li
                            key={clinique.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3"
                        >
                            <span
                                aria-hidden
                                className="size-3 shrink-0 rounded-full"
                                style={{ backgroundColor: clinique.couleur }}
                            />
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">{clinique.nom}</p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {clinique.adresse ?? clinique.ville}
                                </p>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {clinique.praticiens}{' '}
                                {clinique.praticiens > 1
                                    ? 'praticiens'
                                    : 'praticien'}
                            </p>
                            {!clinique.active && (
                                <Badge variant="secondary">Désactivée</Badge>
                            )}
                            <Link
                                href={edit(clinique.id)}
                                className="text-sm font-medium text-link underline-offset-4 hover:underline"
                            >
                                Modifier
                                <span className="sr-only"> {clinique.nom}</span>
                            </Link>
                        </li>
                    ))}
                </ul>
            </ReferentielLayout>
        </>
    );
}
