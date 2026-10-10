import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, FolderHeart } from 'lucide-react';
import { useState } from 'react';
import RendezVousController from '@/actions/App/Http/Controllers/Praticien/RendezVousController';
import Heading from '@/components/heading';
import { EditeurCompteRendu } from '@/components/medlink/dossier/editeur-compte-rendu';
import InputError from '@/components/input-error';
import RechercheCreneaux from '@/components/medlink/rendez-vous/recherche-creneaux';
import { Badge } from '@/components/ui/badge';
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
import { formatMoment } from '@/lib/dates';
import { agenda } from '@/routes/praticien';
import { show } from '@/routes/praticien/rendez-vous';
import type {
    Creneau,
    SemaineCreneaux,
    StatutRendezVous,
} from '@/types/rendez-vous';

type RendezVousDetail = {
    id: number;
    debut: string;
    fin: string;
    statut: StatutRendezVous;
    patientNom: string;
    dossier: string;
    clinique: { nom: string; couleur: string };
    motif: string | null;
    modifiable: boolean;
    nonHonorable: boolean;
};

const STATUTS: Record<StatutRendezVous, string> = {
    confirme: 'Confirmé',
    annule: 'Annulé',
    non_honore: 'Non honoré',
};

function Deplacer({
    rdv,
    creneau,
    onClose,
}: {
    rdv: RendezVousDetail;
    creneau: Creneau;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Déplacer le rendez-vous ?</DialogTitle>
                    <DialogDescription className="first-letter:uppercase">
                        {formatMoment(rdv.debut)} →{' '}
                        {formatMoment(creneau.debut)}, clinique{' '}
                        {creneau.cliniqueNom}. {rdv.patientNom} sera prévenu par
                        email.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...RendezVousController.move.form(rdv.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                >
                    {({ errors, processing }) => (
                        <>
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
                            <InputError message={errors.debut} />
                            <DialogFooter className="mt-4">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Retour
                                </Button>
                                <Button disabled={processing}>
                                    Confirmer le déplacement
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function Annuler({ rdv }: { rdv: RendezVousDetail }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="destructive">Annuler le rendez-vous</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Annuler ce rendez-vous ?</DialogTitle>
                    <DialogDescription>
                        {rdv.patientNom} recevra un email avec vos trois
                        prochains créneaux libres.
                    </DialogDescription>
                </DialogHeader>
                <Form {...RendezVousController.destroy.form(rdv.id)}>
                    {({ errors, processing }) => (
                        <>
                            <InputError message={errors.debut} />
                            <DialogFooter className="mt-4">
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

export default function RendezVousPraticien({
    rendezVous: rdv,
    dossierUrl,
    patientId,
    ...semaine
}: SemaineCreneaux & {
    rendezVous: RendezVousDetail;
    dossierUrl: string;
    patientId: number;
}) {
    const [choisi, setChoisi] = useState<Creneau | null>(null);

    return (
        <>
            <Head title="Rendez-vous" />
            <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={agenda()}>
                        <ArrowLeft /> Retour à l’agenda
                    </Link>
                </Button>
                <Heading
                    title={rdv.patientNom}
                    description={`Dossier ${rdv.dossier}`}
                />

                <section
                    className="grid gap-4 rounded-lg border p-5 sm:grid-cols-[1fr_auto]"
                    style={{ borderLeft: `4px solid ${rdv.clinique.couleur}` }}
                >
                    <dl className="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-2 text-sm">
                        <dt className="text-muted-foreground">Date</dt>
                        <dd className="first-letter:uppercase">
                            {formatMoment(rdv.debut)}
                        </dd>
                        <dt className="text-muted-foreground">Clinique</dt>
                        <dd>{rdv.clinique.nom}</dd>
                        <dt className="text-muted-foreground">Motif</dt>
                        <dd>{rdv.motif ?? 'Non précisé'}</dd>
                        <dt className="text-muted-foreground">Statut</dt>
                        <dd>
                            <Badge variant="secondary">
                                {STATUTS[rdv.statut]}
                            </Badge>
                        </dd>
                    </dl>
                    <div className="flex flex-col items-start gap-2 sm:items-end">
                        <Button variant="outline" asChild>
                            <Link href={dossierUrl}>
                                <FolderHeart /> Ouvrir le dossier
                            </Link>
                        </Button>
                        {rdv.statut !== 'annule' && (
                            <EditeurCompteRendu
                                patientId={patientId}
                                rendezVousId={rdv.id}
                                libelle="Rédiger le compte-rendu"
                            />
                        )}
                        {rdv.modifiable && <Annuler rdv={rdv} />}
                        {rdv.nonHonorable && (
                            <Form {...RendezVousController.noShow.form(rdv.id)}>
                                {({ processing }) => (
                                    <Button
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Marquer non honoré
                                    </Button>
                                )}
                            </Form>
                        )}
                    </div>
                </section>

                {rdv.modifiable && (
                    <section className="space-y-4">
                        <h2 className="text-lg font-semibold">
                            Déplacer vers un autre de vos créneaux libres à la
                            clinique {rdv.clinique.nom}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Le patient a choisi cette clinique : pour une autre
                            ville, annulez le rendez-vous, il recevra vos
                            prochains créneaux libres.
                        </p>
                        <RechercheCreneaux
                            semaine={semaine}
                            hrefFor={(query) => show.url(rdv.id, { query })}
                            onChoisir={setChoisi}
                            masquer={['specialite', 'clinique', 'praticien']}
                        />
                    </section>
                )}
            </div>

            {choisi && (
                <Deplacer
                    rdv={rdv}
                    creneau={choisi}
                    onClose={() => setChoisi(null)}
                />
            )}
        </>
    );
}
