import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import RendezVousController from '@/actions/App/Http/Controllers/Administratif/RendezVousController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import RechercheCreneaux from '@/components/medlink/rendez-vous/recherche-creneaux';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatMoment } from '@/lib/dates';
import { create, index } from '@/routes/administratif/rendez-vous';
import type { Creneau, SemaineCreneaux } from '@/types/rendez-vous';

type Props = SemaineCreneaux & {
    patient: { id: number; dossier: string; nom: string };
    remplace: { id: number; debut: string; praticienNom: string } | null;
};

/** Confirmation sans motif : le standard ne le saisit pas et ne le voit pas. */
function Confirmation({
    creneau,
    patient,
    remplace,
    onClose,
}: {
    creneau: Creneau;
    patient: Props['patient'];
    remplace: Props['remplace'];
    onClose: () => void;
}) {
    const form = remplace
        ? RendezVousController.move.form(remplace.id)
        : RendezVousController.store.form(patient.id);

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {remplace
                            ? 'Déplacer le rendez-vous'
                            : 'Confirmer le rendez-vous'}
                    </DialogTitle>
                    <DialogDescription>
                        Vérifiez les informations avec le patient avant de
                        confirmer.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...form}
                    options={{ preserveScroll: true }}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            {!remplace && (
                                <input
                                    type="hidden"
                                    name="praticien_id"
                                    value={creneau.praticienId}
                                />
                            )}
                            <input
                                type="hidden"
                                name="clinique_id"
                                value={creneau.cliniqueId}
                            />
                            <input
                                type="hidden"
                                name="debut"
                                value={creneau.debut}
                            />
                            <dl className="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-2 text-sm">
                                <dt className="text-muted-foreground">
                                    Patient
                                </dt>
                                <dd>
                                    {patient.nom} ({patient.dossier})
                                </dd>
                                <dt className="text-muted-foreground">
                                    Praticien
                                </dt>
                                <dd>
                                    {creneau.praticienNom} ({creneau.specialite}
                                    )
                                </dd>
                                <dt className="text-muted-foreground">
                                    Clinique
                                </dt>
                                <dd>{creneau.cliniqueNom}</dd>
                                <dt className="text-muted-foreground">Date</dt>
                                <dd className="first-letter:uppercase">
                                    {formatMoment(creneau.debut)}
                                </dd>
                                {remplace && (
                                    <>
                                        <dt className="text-muted-foreground">
                                            Remplace
                                        </dt>
                                        <dd className="first-letter:uppercase">
                                            {formatMoment(remplace.debut)}
                                        </dd>
                                    </>
                                )}
                            </dl>
                            <InputError message={errors.debut} />
                            <InputError message={errors.praticien_id} />
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Retour
                                </Button>
                                <Button disabled={processing}>
                                    {remplace
                                        ? 'Confirmer le déplacement'
                                        : 'Confirmer le rendez-vous'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function NouveauRendezVousStandard(props: Props) {
    const [choisi, setChoisi] = useState<Creneau | null>(null);
    const { patient, remplace } = props;

    return (
        <>
            <Head title="Prendre rendez-vous" />
            <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={index({ query: { dossier: patient.dossier } })}>
                        <ArrowLeft /> Retour au dossier
                    </Link>
                </Button>
                <Heading
                    title={
                        remplace
                            ? 'Déplacer un rendez-vous'
                            : 'Prendre rendez-vous'
                    }
                    description={`Pour ${patient.nom}, dossier ${patient.dossier}`}
                />

                {remplace && (
                    <p
                        role="status"
                        className="rounded-md border bg-accent px-4 py-3 text-sm"
                    >
                        Vous déplacez le rendez-vous du{' '}
                        {formatMoment(remplace.debut)} avec{' '}
                        {remplace.praticienNom}. L’ancien rendez-vous ne sera
                        annulé qu’une fois le nouveau confirmé.
                    </p>
                )}

                <RechercheCreneaux
                    semaine={props}
                    hrefFor={(query) =>
                        create.url(patient.id, {
                            query: remplace
                                ? { ...query, remplace: remplace.id }
                                : query,
                        })
                    }
                    onChoisir={setChoisi}
                    masquer={remplace ? ['specialite', 'praticien'] : []}
                />
            </div>

            {choisi && (
                <Confirmation
                    creneau={choisi}
                    patient={patient}
                    remplace={remplace}
                    onClose={() => setChoisi(null)}
                />
            )}
        </>
    );
}
