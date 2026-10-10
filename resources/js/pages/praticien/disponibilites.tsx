import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import DisponibiliteController from '@/actions/App/Http/Controllers/Agenda/DisponibiliteController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ConflitsBandeau from '@/components/medlink/rendez-vous/conflits-bandeau';
import AbsenceController from '@/actions/App/Http/Controllers/Agenda/AbsenceController';
import { formatMoment } from '@/lib/dates';
import { JOURS } from '@/types/agenda';
import type { AbsenceItem, CliniqueOption, Plage } from '@/types/agenda';
import type { ConflitRendezVous } from '@/types/rendez-vous';

type Props = {
    fiche: boolean;
    plages: Plage[];
    absences: AbsenceItem[];
    cliniques: CliniqueOption[];
    dureeMinutes: number | null;
    conflits: ConflitRendezVous[];
};

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

function PlageDialog({
    plage,
    cliniques,
}: {
    plage?: Plage;
    cliniques: CliniqueOption[];
}) {
    const [open, setOpen] = useState(false);
    const form = plage
        ? DisponibiliteController.update.form(plage.id)
        : DisponibiliteController.store.form();

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                {plage ? (
                    <Button variant="ghost" size="sm">
                        Modifier
                        <span className="sr-only">
                            {' '}
                            la plage du {JOURS[plage.jour].toLowerCase()}{' '}
                            {plage.debut}–{plage.fin}
                        </span>
                    </Button>
                ) : (
                    <Button>Ajouter une plage</Button>
                )}
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {plage ? 'Modifier la plage' : 'Nouvelle plage'}
                    </DialogTitle>
                    <DialogDescription>
                        La plage se répète chaque semaine. Elle ne peut ni
                        chevaucher une autre de vos plages, ni être trop proche
                        d’une plage dans une autre clinique : prévoyez le temps
                        de trajet.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...form}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="jour">Jour</Label>
                                <select
                                    id="jour"
                                    name="jour"
                                    defaultValue={plage?.jour ?? 1}
                                    className={selectClass}
                                >
                                    {Object.entries(JOURS).map(
                                        ([numero, nom]) => (
                                            <option key={numero} value={numero}>
                                                {nom}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError message={errors.jour} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="clinique_id">Clinique</Label>
                                <select
                                    id="clinique_id"
                                    name="clinique_id"
                                    defaultValue={
                                        plage?.cliniqueId ?? cliniques[0]?.id
                                    }
                                    className={selectClass}
                                >
                                    {cliniques.map((clinique) => (
                                        <option
                                            key={clinique.id}
                                            value={clinique.id}
                                        >
                                            {clinique.nom}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.clinique_id} />
                            </div>
                            <div className="grid grid-cols-2 gap-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="debut">Début</Label>
                                    <Input
                                        id="debut"
                                        name="debut"
                                        type="time"
                                        step={300}
                                        min="07:00"
                                        max="21:00"
                                        defaultValue={plage?.debut ?? '08:00'}
                                        required
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="fin">Fin</Label>
                                    <Input
                                        id="fin"
                                        name="fin"
                                        type="time"
                                        step={300}
                                        min="07:00"
                                        max="21:00"
                                        defaultValue={plage?.fin ?? '12:00'}
                                        required
                                    />
                                </div>
                            </div>
                            <InputError message={errors.debut ?? errors.fin} />
                            <DialogFooter>
                                <Button disabled={processing}>
                                    {plage
                                        ? 'Enregistrer la plage'
                                        : 'Ajouter la plage'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function PlageCard({
    plage,
    cliniques,
    dureeMinutes,
}: {
    plage: Plage;
    cliniques: CliniqueOption[];
    dureeMinutes: number;
}) {
    return (
        <li
            className="rounded-md border border-l-4 bg-card px-3 py-2"
            style={{ borderLeftColor: plage.couleur }}
        >
            <p className="font-medium tabular-nums">
                {plage.debut}–{plage.fin}
            </p>
            <p className="text-sm">{plage.cliniqueNom}</p>
            <p
                className={
                    plage.nbCreneaux === 0
                        ? 'text-sm text-destructive'
                        : 'text-sm text-muted-foreground'
                }
            >
                {plage.nbCreneaux === 0
                    ? `Aucun créneau : plage plus courte qu’une consultation (${dureeMinutes} min)`
                    : `${plage.nbCreneaux} ${plage.nbCreneaux > 1 ? 'créneaux' : 'créneau'} de ${dureeMinutes} min`}
            </p>
            {plage.alerteTrajet && (
                <p role="alert" className="mt-1 text-sm text-destructive">
                    {plage.alerteTrajet}
                </p>
            )}
            {!plage.cliniqueActive && (
                <Badge variant="secondary" className="mt-1">
                    Clinique désactivée : aucun créneau proposé
                </Badge>
            )}
            <div className="mt-1 -ml-3 flex flex-wrap">
                {plage.cliniqueActive && (
                    <PlageDialog plage={plage} cliniques={cliniques} />
                )}
                <Form
                    {...DisponibiliteController.destroy.form(plage.id)}
                    options={{ preserveScroll: true }}
                    onBefore={() =>
                        window.confirm(
                            'Supprimer cette plage de votre semaine ?',
                        )
                    }
                >
                    {({ processing }) => (
                        <Button variant="ghost" size="sm" disabled={processing}>
                            Supprimer
                            <span className="sr-only">
                                {' '}
                                la plage du {JOURS[
                                    plage.jour
                                ].toLowerCase()}{' '}
                                {plage.debut}–{plage.fin}
                            </span>
                        </Button>
                    )}
                </Form>
            </div>
        </li>
    );
}

function Absences({
    absences,
    cliniques,
}: {
    absences: AbsenceItem[];
    cliniques: CliniqueOption[];
}) {
    return (
        <section aria-labelledby="absences" className="space-y-4 border-t pt-6">
            <Heading
                variant="small"
                title="Absences"
                description="Congés, formations, empêchements : vos créneaux disparaissent sur la période. Aucun motif n’est demandé."
            />

            {absences.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Aucune absence à venir.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {absences.map((absence) => (
                        <li
                            key={absence.id}
                            className="flex flex-wrap items-center justify-between gap-2 px-4 py-2"
                        >
                            <div className="text-sm">
                                <p className="font-medium first-letter:uppercase">
                                    Du {formatMoment(absence.debut)} au{' '}
                                    {formatMoment(absence.fin)}
                                </p>
                                <p className="text-muted-foreground">
                                    {absence.cliniqueNom ??
                                        'Toutes vos cliniques'}
                                </p>
                            </div>
                            <Form
                                {...AbsenceController.destroy.form(absence.id)}
                                options={{ preserveScroll: true }}
                                onBefore={() =>
                                    window.confirm('Supprimer cette absence ?')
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
                                            l’absence du{' '}
                                            {formatMoment(absence.debut)}
                                        </span>
                                    </Button>
                                )}
                            </Form>
                        </li>
                    ))}
                </ul>
            )}

            <Form
                {...AbsenceController.store.form()}
                options={{ preserveScroll: true }}
                resetOnSuccess
                className="grid max-w-3xl gap-4 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="absence-debut">Du</Label>
                            <Input
                                id="absence-debut"
                                name="debut"
                                type="datetime-local"
                                step={300}
                                required
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="absence-fin">Au</Label>
                            <Input
                                id="absence-fin"
                                name="fin"
                                type="datetime-local"
                                step={300}
                                required
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="absence-clinique">Clinique</Label>
                            <select
                                id="absence-clinique"
                                name="clinique_id"
                                defaultValue=""
                                className={selectClass}
                            >
                                <option value="">Toutes mes cliniques</option>
                                {cliniques.map((clinique) => (
                                    <option
                                        key={clinique.id}
                                        value={clinique.id}
                                    >
                                        {clinique.nom}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <Button disabled={processing}>Ajouter l’absence</Button>
                        <InputError
                            className="sm:col-span-4"
                            message={
                                errors.debut ?? errors.fin ?? errors.clinique_id
                            }
                        />
                    </>
                )}
            </Form>
        </section>
    );
}

export default function Disponibilites({
    fiche,
    plages,
    absences,
    cliniques,
    dureeMinutes,
    conflits,
}: Props) {
    return (
        <>
            <Head title="Mes disponibilités" />
            <div className="mx-auto w-full max-w-6xl space-y-8 px-4 py-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Mes disponibilités"
                        description={
                            dureeMinutes
                                ? `Votre semaine type, découpée en consultations de ${dureeMinutes} minutes`
                                : 'Votre semaine type'
                        }
                    />
                    {fiche && cliniques.length > 0 && (
                        <PlageDialog cliniques={cliniques} />
                    )}
                </div>

                <ConflitsBandeau conflits={conflits} />

                {!fiche ? (
                    <p
                        role="status"
                        className="rounded-md border bg-accent px-4 py-3 text-sm"
                    >
                        Votre fiche praticien n’est pas encore complétée par
                        l’administration. Vos disponibilités seront modifiables
                        dès qu’une spécialité et des cliniques vous seront
                        attribuées.
                    </p>
                ) : (
                    <section aria-labelledby="semaine-type">
                        <h2 id="semaine-type" className="sr-only">
                            Semaine type
                        </h2>
                        <ol className="grid gap-x-4 gap-y-6 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-7">
                            {Object.entries(JOURS).map(([numero, nom]) => {
                                const duJour = plages.filter(
                                    (plage) => plage.jour === Number(numero),
                                );

                                return (
                                    <li key={numero} className="space-y-2">
                                        <h3 className="border-b pb-1 text-sm font-semibold">
                                            {nom}
                                        </h3>
                                        {duJour.length === 0 ? (
                                            <p className="text-sm text-muted-foreground">
                                                Pas de consultation
                                            </p>
                                        ) : (
                                            <ul className="space-y-2">
                                                {duJour.map((plage) => (
                                                    <PlageCard
                                                        key={plage.id}
                                                        plage={plage}
                                                        cliniques={cliniques}
                                                        dureeMinutes={
                                                            dureeMinutes ?? 0
                                                        }
                                                    />
                                                ))}
                                            </ul>
                                        )}
                                    </li>
                                );
                            })}
                        </ol>
                    </section>
                )}

                {fiche && (
                    <Absences absences={absences} cliniques={cliniques} />
                )}
            </div>
        </>
    );
}
