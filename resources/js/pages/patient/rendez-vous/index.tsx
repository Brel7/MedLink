import { Form, Head, Link } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';
import { useState } from 'react';
import RendezVousController from '@/actions/App/Http/Controllers/Patient/RendezVousController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
import { create } from '@/routes/patient/rendez-vous';
import type { StatutRendezVous } from '@/types/rendez-vous';

export type RendezVousPatient = {
    id: number;
    debut: string;
    fin: string;
    statut: StatutRendezVous;
    annulePar: 'patient' | 'praticien' | 'administratif' | null;
    clinique: { nom: string; couleur: string; adresse: string | null };
    praticienNom: string;
    specialite: string;
    motif: string | null;
    modifiable: boolean;
};

const ANNULE_PAR: Record<string, string> = {
    patient: 'par vous',
    praticien: 'par le praticien',
    administratif: 'par la clinique',
};

function StatutBadge({ rdv }: { rdv: RendezVousPatient }) {
    if (rdv.statut === 'annule') {
        return (
            <Badge variant="outline">
                Annulé {rdv.annulePar ? ANNULE_PAR[rdv.annulePar] : ''}
            </Badge>
        );
    }

    if (rdv.statut === 'non_honore') {
        return <Badge variant="destructive">Non honoré</Badge>;
    }

    return <Badge variant="secondary">Confirmé</Badge>;
}

export function CarteRendezVous({
    rdv,
    actions,
}: {
    rdv: RendezVousPatient;
    actions?: React.ReactNode;
}) {
    return (
        <li
            className="grid gap-3 rounded-lg border p-4 sm:grid-cols-[1fr_auto]"
            style={{ borderLeft: `4px solid ${rdv.clinique.couleur}` }}
        >
            <div className="space-y-1 text-sm">
                <p className="font-semibold first-letter:uppercase">
                    {formatMoment(rdv.debut)}
                </p>
                <p>
                    {rdv.praticienNom} · {rdv.specialite}
                </p>
                <p className="text-muted-foreground">
                    Clinique {rdv.clinique.nom}
                    {rdv.clinique.adresse ? ` — ${rdv.clinique.adresse}` : ''}
                </p>
                {rdv.motif && (
                    <p className="text-muted-foreground">Motif : {rdv.motif}</p>
                )}
            </div>
            <div className="flex flex-col items-start gap-2 sm:items-end">
                <StatutBadge rdv={rdv} />
                {actions}
            </div>
        </li>
    );
}

function Annuler({ rdv }: { rdv: RendezVousPatient }) {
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
                        clinique {rdv.clinique.nom}. Le créneau sera libéré et
                        votre praticien prévenu.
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

function Actions({ rdv }: { rdv: RendezVousPatient }) {
    if (!rdv.modifiable) {
        return (
            <p className="max-w-56 text-xs text-muted-foreground sm:text-right">
                Moins de 24 h : contactez la clinique {rdv.clinique.nom} pour
                l’annuler ou le déplacer.
            </p>
        );
    }

    return (
        <div className="flex gap-2">
            <Button variant="outline" size="sm" asChild>
                <Link href={create({ query: { remplace: rdv.id } })}>
                    Déplacer
                </Link>
            </Button>
            <Annuler rdv={rdv} />
        </div>
    );
}

export default function MesRendezVous({
    dossier,
    aVenir,
    passes,
}: {
    dossier: boolean;
    aVenir: RendezVousPatient[];
    passes: RendezVousPatient[];
}) {
    const [onglet, setOnglet] = useState<'aVenir' | 'passes'>('aVenir');
    const liste = onglet === 'aVenir' ? aVenir : passes;

    return (
        <>
            <Head title="Mes rendez-vous" />
            <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Mes rendez-vous"
                        description="Vos rendez-vous dans les cliniques MedLink"
                    />
                    {dossier && (
                        <Button asChild>
                            <Link href={create()}>
                                <CalendarPlus /> Prendre un rendez-vous
                            </Link>
                        </Button>
                    )}
                </div>

                <div
                    role="tablist"
                    aria-label="Rendez-vous"
                    className="inline-flex rounded-md border p-1"
                >
                    {(
                        [
                            ['aVenir', `À venir (${aVenir.length})`],
                            ['passes', `Passés et annulés (${passes.length})`],
                        ] as const
                    ).map(([cle, libelle]) => (
                        <button
                            key={cle}
                            role="tab"
                            type="button"
                            aria-selected={onglet === cle}
                            onClick={() => setOnglet(cle)}
                            className={`rounded px-3 py-1.5 text-sm ${onglet === cle ? 'bg-primary text-primary-foreground' : 'text-muted-foreground'}`}
                        >
                            {libelle}
                        </button>
                    ))}
                </div>

                {liste.length === 0 ? (
                    <p className="rounded-md border bg-accent px-4 py-3 text-sm">
                        {onglet === 'aVenir'
                            ? 'Aucun rendez-vous à venir.'
                            : 'Aucun rendez-vous passé.'}
                    </p>
                ) : (
                    <ul className="space-y-3" role="tabpanel">
                        {liste.map((rdv) => (
                            <CarteRendezVous
                                key={rdv.id}
                                rdv={rdv}
                                actions={
                                    onglet === 'aVenir' ? (
                                        <Actions rdv={rdv} />
                                    ) : undefined
                                }
                            />
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
