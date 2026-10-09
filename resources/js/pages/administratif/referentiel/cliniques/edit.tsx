import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import CliniqueController from '@/actions/App/Http/Controllers/Referentiel/CliniqueController';
import FermetureController from '@/actions/App/Http/Controllers/Referentiel/FermetureController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ReferentielLayout from '@/components/medlink/referentiel-layout';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatLongDate, todayInTunis } from '@/lib/dates';
import { index } from '@/routes/administratif/referentiel/cliniques';

type Props = {
    clinique: {
        id: number;
        nom: string;
        ville: string;
        adresse: string | null;
        couleur: string;
        active: boolean;
    };
    fermetures: { id: number; date: string; libelle: string }[];
};

export default function CliniqueEdit({ clinique, fermetures }: Props) {
    const [couleur, setCouleur] = useState(clinique.couleur);

    return (
        <>
            <Head title={`Clinique de ${clinique.nom}`} />
            <ReferentielLayout current="cliniques">
                <Link
                    href={index()}
                    className="text-sm text-muted-foreground hover:text-foreground"
                >
                    ← Toutes les cliniques
                </Link>

                <section className="space-y-6">
                    <Heading
                        variant="small"
                        title={`Clinique de ${clinique.nom}`}
                        description="Une clinique désactivée ne propose plus aucun créneau"
                    />

                    <Form
                        {...CliniqueController.update.form(clinique.id)}
                        options={{ preserveScroll: true }}
                        className="grid max-w-xl gap-6"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="nom">Nom</Label>
                                    <Input
                                        id="nom"
                                        name="nom"
                                        defaultValue={clinique.nom}
                                        required
                                        maxLength={120}
                                    />
                                    <InputError message={errors.nom} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="ville">Ville</Label>
                                    <Input
                                        id="ville"
                                        name="ville"
                                        defaultValue={clinique.ville}
                                        required
                                        maxLength={120}
                                    />
                                    <InputError message={errors.ville} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="adresse">Adresse</Label>
                                    <Input
                                        id="adresse"
                                        name="adresse"
                                        defaultValue={clinique.adresse ?? ''}
                                        maxLength={255}
                                    />
                                    <InputError message={errors.adresse} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="couleur">
                                        Couleur dans l’agenda
                                    </Label>
                                    <div className="flex items-center gap-3">
                                        <input
                                            type="color"
                                            aria-label="Choisir la couleur"
                                            value={couleur}
                                            onChange={(event) =>
                                                setCouleur(
                                                    event.target.value.toUpperCase(),
                                                )
                                            }
                                            className="h-9 w-12 cursor-pointer rounded-md border bg-transparent"
                                        />
                                        <Input
                                            id="couleur"
                                            name="couleur"
                                            value={couleur}
                                            onChange={(event) =>
                                                setCouleur(event.target.value)
                                            }
                                            className="w-32 font-mono"
                                            required
                                        />
                                    </div>
                                    <InputError message={errors.couleur} />
                                </div>
                                <div className="flex items-center gap-3">
                                    <Checkbox
                                        id="active"
                                        name="active"
                                        defaultChecked={clinique.active}
                                    />
                                    <Label htmlFor="active">
                                        Clinique active
                                    </Label>
                                </div>
                                <div>
                                    <Button disabled={processing}>
                                        Enregistrer la clinique
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </section>

                <section className="space-y-6 border-t pt-6">
                    <Heading
                        variant="small"
                        title="Fermetures"
                        description="Jours fériés et fermetures exceptionnelles : aucun créneau n’est proposé ces jours-là"
                    />

                    {fermetures.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Aucune fermeture à venir.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {fermetures.map((fermeture) => (
                                <li
                                    key={fermeture.id}
                                    className="flex items-center justify-between gap-4 px-4 py-2"
                                >
                                    <div>
                                        <p className="text-sm font-medium first-letter:uppercase">
                                            {formatLongDate(fermeture.date)}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {fermeture.libelle}
                                        </p>
                                    </div>
                                    <Form
                                        {...FermetureController.destroy.form(
                                            fermeture.id,
                                        )}
                                        options={{ preserveScroll: true }}
                                        onBefore={() =>
                                            window.confirm(
                                                'Supprimer cette fermeture ?',
                                            )
                                        }
                                    >
                                        {({ processing }) => (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                disabled={processing}
                                            >
                                                Supprimer
                                                <span className="sr-only">
                                                    {' '}
                                                    la fermeture du{' '}
                                                    {formatLongDate(
                                                        fermeture.date,
                                                    )}
                                                </span>
                                            </Button>
                                        )}
                                    </Form>
                                </li>
                            ))}
                        </ul>
                    )}

                    <Form
                        {...FermetureController.store.form(clinique.id)}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="grid max-w-xl gap-4 sm:grid-cols-[auto_1fr_auto] sm:items-end"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="date">Date</Label>
                                    <Input
                                        id="date"
                                        name="date"
                                        type="date"
                                        min={todayInTunis()}
                                        required
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="libelle">Libellé</Label>
                                    <Input
                                        id="libelle"
                                        name="libelle"
                                        placeholder="Aïd el-Fitr"
                                        maxLength={120}
                                        required
                                    />
                                </div>
                                <Button disabled={processing}>
                                    Ajouter la fermeture
                                </Button>
                                <InputError
                                    className="sm:col-span-3"
                                    message={errors.date ?? errors.libelle}
                                />
                            </>
                        )}
                    </Form>
                </section>
            </ReferentielLayout>
        </>
    );
}
