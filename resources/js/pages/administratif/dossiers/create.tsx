import { Form, Head, Link } from '@inertiajs/react';
import DossierPatientController from '@/actions/App/Http/Controllers/Administratif/DossierPatientController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/administratif/dossiers';

/** Nouveau dossier (ADM-04) : l'identité est contrôlée sur pièce ; le numéro de la pièce n'est pas conservé. */
export default function DossierCreate() {
    return (
        <>
            <Head title="Nouveau dossier" />
            <div className="flex max-w-xl flex-col gap-6 p-4">
                <Heading
                    title="Nouveau dossier patient"
                    description="Le numéro de dossier est attribué automatiquement."
                />

                <Form
                    {...DossierPatientController.store.form()}
                    className="grid gap-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="nom">Nom</Label>
                                <Input
                                    id="nom"
                                    name="nom"
                                    required
                                    maxLength={100}
                                    autoComplete="off"
                                />
                                <InputError message={errors.nom} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="prenom">Prénom</Label>
                                <Input
                                    id="prenom"
                                    name="prenom"
                                    required
                                    maxLength={100}
                                    autoComplete="off"
                                />
                                <InputError message={errors.prenom} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="date_naissance">
                                    Date de naissance
                                </Label>
                                <Input
                                    id="date_naissance"
                                    name="date_naissance"
                                    type="date"
                                    required
                                    className="w-48"
                                />
                                <InputError message={errors.date_naissance} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="telephone">
                                    Téléphone (facultatif)
                                </Label>
                                <Input
                                    id="telephone"
                                    name="telephone"
                                    type="tel"
                                    placeholder="+216 22 333 444"
                                    className="w-56"
                                    autoComplete="off"
                                />
                                <InputError message={errors.telephone} />
                            </div>
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="identite_controlee"
                                    name="identite_controlee"
                                    value="1"
                                />
                                <div className="grid gap-1">
                                    <Label htmlFor="identite_controlee">
                                        Identité contrôlée sur pièce
                                    </Label>
                                    <p className="text-sm text-muted-foreground">
                                        Carte d’identité ou passeport présenté
                                        en clinique. Son numéro n’est pas
                                        enregistré.
                                    </p>
                                    <InputError
                                        message={errors.identite_controlee}
                                    />
                                </div>
                            </div>
                            <div className="flex items-center gap-4">
                                <Button disabled={processing}>
                                    Créer le dossier
                                </Button>
                                <Link
                                    href={index()}
                                    className="text-sm text-muted-foreground underline-offset-4 hover:underline"
                                >
                                    Annuler
                                </Link>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
