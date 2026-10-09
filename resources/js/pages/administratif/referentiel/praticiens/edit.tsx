import { Form, Head, Link } from '@inertiajs/react';
import PraticienController from '@/actions/App/Http/Controllers/Referentiel/PraticienController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ReferentielLayout from '@/components/medlink/referentiel-layout';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/administratif/referentiel/praticiens';

type Props = {
    praticien: {
        userId: number;
        nom: string;
        email: string;
        specialiteId: number | null;
        cliniques: number[];
    };
    specialites: {
        id: number;
        libelle: string;
        duree_minutes: number;
        active: boolean;
    }[];
    cliniques: { id: number; nom: string; couleur: string; active: boolean }[];
};

export default function PraticienEdit({
    praticien,
    specialites,
    cliniques,
}: Props) {
    return (
        <>
            <Head title={praticien.nom} />
            <ReferentielLayout current="praticiens">
                <Link
                    href={index()}
                    className="text-sm text-muted-foreground hover:text-foreground"
                >
                    ← Tous les praticiens
                </Link>

                <Heading
                    variant="small"
                    title={praticien.nom}
                    description={praticien.email}
                />

                <Form
                    {...PraticienController.update.form(praticien.userId)}
                    options={{ preserveScroll: true }}
                    className="grid max-w-xl gap-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="specialite_id">
                                    Spécialité
                                </Label>
                                <select
                                    id="specialite_id"
                                    name="specialite_id"
                                    defaultValue={praticien.specialiteId ?? ''}
                                    required
                                    className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                >
                                    <option value="" disabled>
                                        Choisir une spécialité
                                    </option>
                                    {specialites.map((specialite) => (
                                        <option
                                            key={specialite.id}
                                            value={specialite.id}
                                            disabled={!specialite.active}
                                        >
                                            {specialite.libelle} (
                                            {specialite.duree_minutes} min)
                                            {specialite.active
                                                ? ''
                                                : ' — désactivée'}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.specialite_id} />
                            </div>

                            <fieldset className="grid gap-3">
                                <legend className="mb-1 text-sm font-medium">
                                    Cliniques d’exercice
                                </legend>
                                {cliniques.map((clinique) => (
                                    <div
                                        key={clinique.id}
                                        className="flex items-center gap-3"
                                    >
                                        <Checkbox
                                            id={`clinique-${clinique.id}`}
                                            name="cliniques[]"
                                            value={String(clinique.id)}
                                            defaultChecked={praticien.cliniques.includes(
                                                clinique.id,
                                            )}
                                        />
                                        <span
                                            aria-hidden
                                            className="size-2.5 rounded-full"
                                            style={{
                                                backgroundColor:
                                                    clinique.couleur,
                                            }}
                                        />
                                        <Label
                                            htmlFor={`clinique-${clinique.id}`}
                                        >
                                            {clinique.nom}
                                            {!clinique.active &&
                                                ' (désactivée)'}
                                        </Label>
                                    </div>
                                ))}
                                <InputError
                                    message={
                                        errors.cliniques ??
                                        errors['cliniques.0']
                                    }
                                />
                            </fieldset>

                            <div>
                                <Button disabled={processing}>
                                    Enregistrer la fiche
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </ReferentielLayout>
        </>
    );
}
