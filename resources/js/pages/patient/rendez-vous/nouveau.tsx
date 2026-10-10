import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import RendezVousController from '@/actions/App/Http/Controllers/Patient/RendezVousController';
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
import { Label } from '@/components/ui/label';
import { formatMoment } from '@/lib/dates';
import { create } from '@/routes/patient/rendez-vous';
import type { Creneau, SemaineCreneaux } from '@/types/rendez-vous';

type Props = SemaineCreneaux & {
    dossier: boolean;
    remplace: { id: number; debut: string; praticienNom: string } | null;
};

const MOTIF_MAX = 500;

function Recapitulatif({
    creneau,
    remplace,
    onClose,
}: {
    creneau: Creneau;
    remplace: Props['remplace'];
    onClose: () => void;
}) {
    const [motif, setMotif] = useState('');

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
                        Vérifiez les informations avant de confirmer.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...RendezVousController.store.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="praticien_id"
                                value={creneau.praticienId}
                            />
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
                            {remplace && (
                                <input
                                    type="hidden"
                                    name="remplace_id"
                                    value={remplace.id}
                                />
                            )}
                            <dl className="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-2 text-sm">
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
                            {!remplace && (
                                <div className="grid gap-2">
                                    <Label htmlFor="motif">
                                        Motif (facultatif)
                                    </Label>
                                    <textarea
                                        id="motif"
                                        name="motif"
                                        rows={3}
                                        maxLength={MOTIF_MAX}
                                        value={motif}
                                        onChange={(e) =>
                                            setMotif(e.target.value)
                                        }
                                        className="rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                        aria-describedby="motif-aide"
                                    />
                                    <p
                                        id="motif-aide"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Visible uniquement par vous et votre
                                        praticien. Jamais repris dans les
                                        emails. {motif.length}/{MOTIF_MAX}
                                    </p>
                                    <InputError message={errors.motif} />
                                </div>
                            )}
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

export default function NouveauRendezVous(props: Props) {
    const [choisi, setChoisi] = useState<Creneau | null>(null);
    const { dossier, remplace } = props;

    return (
        <>
            <Head title="Prendre rendez-vous" />
            <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6">
                <Heading
                    title={
                        remplace
                            ? 'Déplacer un rendez-vous'
                            : 'Prendre rendez-vous'
                    }
                    description="Choisissez un créneau libre dans l’une des trois cliniques MedLink"
                />

                {remplace && (
                    <p
                        role="status"
                        className="rounded-md border bg-accent px-4 py-3 text-sm"
                    >
                        Vous déplacez votre rendez-vous du{' '}
                        {formatMoment(remplace.debut)} avec{' '}
                        {remplace.praticienNom}. L’ancien rendez-vous ne sera
                        annulé qu’une fois le nouveau confirmé.
                    </p>
                )}

                {!dossier ? (
                    <p
                        role="status"
                        className="rounded-md border bg-accent px-4 py-3 text-sm"
                    >
                        Votre compte n’est rattaché à aucun dossier patient :
                        adressez-vous à l’accueil d’une clinique MedLink.
                    </p>
                ) : (
                    <RechercheCreneaux
                        semaine={props}
                        hrefFor={(query) =>
                            create.url({
                                query: remplace
                                    ? { ...query, remplace: remplace.id }
                                    : query,
                            })
                        }
                        onChoisir={setChoisi}
                        masquer={remplace ? ['specialite', 'praticien'] : []}
                    />
                )}
            </div>

            {choisi && (
                <Recapitulatif
                    creneau={choisi}
                    remplace={remplace}
                    onClose={() => setChoisi(null)}
                />
            )}
        </>
    );
}
