import { Form, Head, Link } from '@inertiajs/react';
import { CalendarPlus, Search } from 'lucide-react';
import RendezVousController from '@/actions/App/Http/Controllers/Administratif/RendezVousController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import {
    CarteRendezVous,
    type RendezVousCarte,
} from '@/components/medlink/rendez-vous/carte-rendez-vous';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMoment } from '@/lib/dates';
import { create } from '@/routes/administratif/rendez-vous';

type Dossier = {
    id: number;
    dossier: string;
    nom: string;
    telephone: string | null;
    compte: boolean;
    rendezVous: RendezVousCarte[];
};

function Annuler({ rdv, patient }: { rdv: RendezVousCarte; patient: Dossier }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    Annuler
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Annuler ce rendez-vous ?</DialogTitle>
                    <DialogDescription className="first-letter:uppercase">
                        {formatMoment(rdv.debut)} avec {rdv.praticienNom},
                        clinique {rdv.clinique.nom}. Le praticien est prévenu
                        dans son portail
                        {patient.compte
                            ? ', le patient par email.'
                            : ' ; le patient n’a pas de compte : prévenez-le par téléphone.'}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...RendezVousController.destroy.form(rdv.id)}
                    options={{ preserveScroll: true }}
                >
                    {({ errors, processing }) => (
                        <>
                            <InputError message={errors.debut} />
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Garder le rendez-vous
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    Annuler le rendez-vous
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function DossierPatient({ patient }: { patient: Dossier }) {
    return (
        <section
            className="space-y-4"
            aria-label={`Dossier ${patient.dossier}`}
        >
            <div className="flex flex-wrap items-start justify-between gap-4 rounded-lg border p-4">
                <dl className="grid grid-cols-[9rem_1fr] gap-x-3 gap-y-1 text-sm">
                    <dt className="text-muted-foreground">Patient</dt>
                    <dd className="font-medium">{patient.nom}</dd>
                    <dt className="text-muted-foreground">Dossier</dt>
                    <dd>{patient.dossier}</dd>
                    <dt className="text-muted-foreground">Téléphone</dt>
                    <dd>{patient.telephone ?? 'Non renseigné'}</dd>
                    <dt className="text-muted-foreground">Compte en ligne</dt>
                    <dd>
                        {patient.compte
                            ? 'Actif : le patient reçoit les emails'
                            : 'Aucun : prévenez le patient par téléphone'}
                    </dd>
                </dl>
                <Button asChild>
                    <Link href={create(patient.id)}>
                        <CalendarPlus /> Prendre un rendez-vous
                    </Link>
                </Button>
            </div>

            {patient.rendezVous.length === 0 ? (
                <p className="rounded-md border bg-accent px-4 py-3 text-sm">
                    Aucun rendez-vous pour ce dossier.
                </p>
            ) : (
                <ul className="space-y-3">
                    {patient.rendezVous.map((rdv) => (
                        <CarteRendezVous
                            key={rdv.id}
                            rdv={rdv}
                            vue="standard"
                            actions={
                                rdv.modifiable ? (
                                    <div className="flex gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={create(patient.id, {
                                                    query: { remplace: rdv.id },
                                                })}
                                            >
                                                Déplacer
                                            </Link>
                                        </Button>
                                        <Annuler rdv={rdv} patient={patient} />
                                    </div>
                                ) : undefined
                            }
                        />
                    ))}
                </ul>
            )}
        </section>
    );
}

export default function RendezVousStandard({
    dossier,
    introuvable,
    patient,
}: {
    dossier: string | null;
    introuvable: boolean;
    patient: Dossier | null;
}) {
    return (
        <>
            <Head title="Rendez-vous" />
            <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-6">
                <Heading
                    title="Rendez-vous"
                    description="Retrouvez un dossier par son numéro pour réserver, déplacer ou annuler un rendez-vous"
                />

                <Form
                    {...RendezVousController.index.form()}
                    className="grid gap-2"
                >
                    <Label htmlFor="dossier">Numéro de dossier</Label>
                    <div className="flex flex-wrap gap-2">
                        <Input
                            id="dossier"
                            name="dossier"
                            defaultValue={dossier ?? ''}
                            placeholder="ML-000102"
                            autoComplete="off"
                            required
                            className="max-w-56"
                            aria-describedby="dossier-aide"
                        />
                        <Button>
                            <Search /> Rechercher
                        </Button>
                    </div>
                    <p
                        id="dossier-aide"
                        className="text-xs text-muted-foreground"
                    >
                        Le numéro complet, tel qu’il a été remis au patient. Il
                        n’y a pas de recherche par nom : un dossier ne s’ouvre
                        qu’avec son numéro.
                    </p>
                </Form>

                {introuvable && (
                    <p
                        role="status"
                        className="rounded-md border bg-accent px-4 py-3 text-sm"
                    >
                        Aucun dossier ne porte ce numéro.
                    </p>
                )}

                {patient && <DossierPatient patient={patient} />}
            </div>
        </>
    );
}
