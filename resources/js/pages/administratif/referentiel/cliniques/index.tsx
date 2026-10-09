import { Form, Head, Link } from '@inertiajs/react';
import TrajetController from '@/actions/App/Http/Controllers/Referentiel/TrajetController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ReferentielLayout from '@/components/medlink/referentiel-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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

type Trajet = { id: number; libelle: string; dureeMinutes: number };

export default function CliniquesIndex({
    cliniques,
    trajets,
}: {
    cliniques: Clinique[];
    trajets: Trajet[];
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

                <section className="space-y-4 border-t pt-6">
                    <Heading
                        variant="small"
                        title="Temps de trajet"
                        description="Le même jour, un praticien ne peut pas avoir deux plages dans deux cliniques sans ce délai entre elles"
                    />
                    <ul className="divide-y rounded-lg border">
                        {trajets.map((trajet) => (
                            <li key={trajet.id} className="px-4 py-3">
                                <Form
                                    {...TrajetController.update.form(trajet.id)}
                                    options={{ preserveScroll: true }}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-2"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <label
                                                htmlFor={`trajet-${trajet.id}`}
                                                className="min-w-40 flex-1 font-medium"
                                            >
                                                {trajet.libelle}
                                            </label>
                                            <div className="flex items-center gap-2">
                                                <Input
                                                    id={`trajet-${trajet.id}`}
                                                    name="duree_minutes"
                                                    type="number"
                                                    min={60}
                                                    max={600}
                                                    step={5}
                                                    defaultValue={
                                                        trajet.dureeMinutes
                                                    }
                                                    className="w-24"
                                                    required
                                                />
                                                <span className="text-sm text-muted-foreground">
                                                    minutes
                                                </span>
                                            </div>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                Enregistrer
                                                <span className="sr-only">
                                                    {' '}
                                                    le trajet {trajet.libelle}
                                                </span>
                                            </Button>
                                            <InputError
                                                className="basis-full"
                                                message={errors.duree_minutes}
                                            />
                                        </>
                                    )}
                                </Form>
                            </li>
                        ))}
                    </ul>
                </section>
            </ReferentielLayout>
        </>
    );
}
