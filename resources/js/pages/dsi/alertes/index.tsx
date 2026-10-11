import { Form, Head, Link } from '@inertiajs/react';
import AlerteController from '@/actions/App/Http/Controllers/Dsi/AlerteController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/dsi/alertes';

type Alerte = {
    id: number;
    regle: string;
    regleLibelle: string;
    resume: string[];
    detecteeLe: string;
    traitee: boolean;
    traiteeLe: string | null;
    traiteePar: string | null;
    note: string | null;
};

type Regle = {
    id: number;
    code: string;
    libelle: string;
    active: boolean;
    seuil: number | null;
    fenetreMinutes: number | null;
    debut: string | null;
    fin: string | null;
    historiqueJours: number | null;
    modifieeLe: string | null;
    modifieePar: string | null;
};

type Props = {
    alertes: {
        data: Alerte[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    filtres: { aTraiter: boolean };
    regles: Regle[];
};

const dateHeure = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Africa/Tunis',
});

/** Alertes de sécurité (DSI-03) : à traiter d’abord ; les seuils se modifient après confirmation par code TOTP. */
export default function AlertesIndex({ alertes, filtres, regles }: Props) {
    return (
        <>
            <Head title="Alertes" />
            <div className="flex flex-col gap-8 p-4">
                <Heading
                    title="Alertes"
                    description="Connexions inhabituelles, consultations en rafale, échecs répétés. L’analyse du journal a lieu toutes les 5 minutes."
                />

                <section
                    className="flex flex-col gap-4"
                    aria-labelledby="liste"
                >
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <h2 id="liste" className="text-lg font-medium">
                            Alertes levées
                        </h2>
                        {filtres.aTraiter ? (
                            <Button asChild variant="outline" size="sm">
                                <Link href={index()}>
                                    Afficher toutes les alertes
                                </Link>
                            </Button>
                        ) : (
                            <Button asChild variant="outline" size="sm">
                                <Link href={index({ query: { a_traiter: 1 } })}>
                                    Seulement les alertes à traiter
                                </Link>
                            </Button>
                        )}
                    </div>

                    {alertes.data.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {filtres.aTraiter
                                ? 'Aucune alerte à traiter.'
                                : 'Aucune alerte pour le moment.'}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {alertes.data.map((alerte) => (
                                <li
                                    key={alerte.id}
                                    className="flex flex-col gap-2 px-4 py-3"
                                >
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <span className="font-medium">
                                            {alerte.regleLibelle}
                                        </span>
                                        <Badge
                                            variant={
                                                alerte.traitee
                                                    ? 'outline'
                                                    : 'secondary'
                                            }
                                        >
                                            {alerte.traitee
                                                ? 'Traitée'
                                                : 'À traiter'}
                                        </Badge>
                                        <span className="text-sm text-muted-foreground">
                                            {dateHeure.format(
                                                new Date(alerte.detecteeLe),
                                            )}
                                        </span>
                                    </div>
                                    <ul className="text-sm text-muted-foreground">
                                        {alerte.resume.map((ligne) => (
                                            <li key={ligne}>{ligne}</li>
                                        ))}
                                    </ul>

                                    {alerte.traitee ? (
                                        <p className="text-sm text-muted-foreground">
                                            Traitée
                                            {alerte.traiteeLe
                                                ? ` le ${dateHeure.format(new Date(alerte.traiteeLe))}`
                                                : ''}
                                            {alerte.traiteePar
                                                ? ` par ${alerte.traiteePar}`
                                                : ''}
                                            {alerte.note
                                                ? ` : ${alerte.note}`
                                                : '.'}
                                        </p>
                                    ) : (
                                        <Form
                                            {...AlerteController.resolve.form(
                                                alerte.id,
                                            )}
                                            options={{ preserveScroll: true }}
                                            className="flex flex-wrap items-start gap-2"
                                        >
                                            {({ errors, processing }) => (
                                                <>
                                                    <div className="grid gap-1">
                                                        <Label
                                                            htmlFor={`note-${alerte.id}`}
                                                            className="sr-only"
                                                        >
                                                            Note (facultative)
                                                        </Label>
                                                        <Input
                                                            id={`note-${alerte.id}`}
                                                            name="note"
                                                            maxLength={500}
                                                            placeholder="Note (facultative)"
                                                            className="w-72"
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.note
                                                            }
                                                        />
                                                    </div>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={processing}
                                                    >
                                                        Marquer comme traitée
                                                    </Button>
                                                </>
                                            )}
                                        </Form>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    {alertes.last_page > 1 && (
                        <nav
                            aria-label="Pages"
                            className="flex items-center justify-between text-sm"
                        >
                            {alertes.prev_page_url ? (
                                <Link href={alertes.prev_page_url}>
                                    Page précédente
                                </Link>
                            ) : (
                                <span />
                            )}
                            <span className="text-muted-foreground">
                                Page {alertes.current_page} sur{' '}
                                {alertes.last_page}
                            </span>
                            {alertes.next_page_url ? (
                                <Link href={alertes.next_page_url}>
                                    Page suivante
                                </Link>
                            ) : (
                                <span />
                            )}
                        </nav>
                    )}
                </section>

                <section
                    className="flex flex-col gap-4"
                    aria-labelledby="regles"
                >
                    <div>
                        <h2 id="regles" className="text-lg font-medium">
                            Règles et seuils
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Toute modification est journalisée avec l’ancienne
                            et la nouvelle valeur. Elle demande votre code
                            d’authentification s’il n’a pas été saisi depuis 5
                            minutes.
                        </p>
                    </div>

                    <ul className="divide-y rounded-lg border">
                        {regles.map((regle) => (
                            <li key={regle.id} className="px-4 py-3">
                                <Form
                                    {...AlerteController.updateRule.form(
                                        regle.id,
                                    )}
                                    options={{ preserveScroll: true }}
                                    className="flex flex-wrap items-end gap-4"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <div className="min-w-48 flex-1">
                                                <p className="font-medium">
                                                    {regle.libelle}
                                                </p>
                                                <p className="text-sm text-muted-foreground">
                                                    {regle.modifieePar &&
                                                    regle.modifieeLe
                                                        ? `Modifiée le ${dateHeure.format(new Date(regle.modifieeLe))} par ${regle.modifieePar}`
                                                        : 'Valeurs initiales'}
                                                </p>
                                            </div>
                                            {regle.seuil !== null && (
                                                <>
                                                    <div className="grid gap-2">
                                                        <Label
                                                            htmlFor={`seuil-${regle.id}`}
                                                        >
                                                            Seuil
                                                        </Label>
                                                        <Input
                                                            id={`seuil-${regle.id}`}
                                                            name="seuil"
                                                            type="number"
                                                            min={1}
                                                            max={1000}
                                                            defaultValue={
                                                                regle.seuil
                                                            }
                                                            className="w-28"
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.seuil
                                                            }
                                                        />
                                                    </div>
                                                    <div className="grid gap-2">
                                                        <Label
                                                            htmlFor={`fenetre-${regle.id}`}
                                                        >
                                                            Fenêtre (minutes)
                                                        </Label>
                                                        <Input
                                                            id={`fenetre-${regle.id}`}
                                                            name="fenetre_minutes"
                                                            type="number"
                                                            min={1}
                                                            max={1440}
                                                            defaultValue={
                                                                regle.fenetreMinutes ??
                                                                undefined
                                                            }
                                                            className="w-28"
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.fenetre_minutes
                                                            }
                                                        />
                                                    </div>
                                                </>
                                            )}
                                            {regle.debut !== null && (
                                                <>
                                                    <div className="grid gap-2">
                                                        <Label
                                                            htmlFor={`debut-${regle.id}`}
                                                        >
                                                            Heure de début
                                                        </Label>
                                                        <Input
                                                            id={`debut-${regle.id}`}
                                                            name="debut"
                                                            type="time"
                                                            defaultValue={
                                                                regle.debut
                                                            }
                                                            aria-describedby={`plage-${regle.id}`}
                                                            className="w-32"
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.debut
                                                            }
                                                        />
                                                    </div>
                                                    <div className="grid gap-2">
                                                        <Label
                                                            htmlFor={`fin-${regle.id}`}
                                                        >
                                                            Heure de fin
                                                        </Label>
                                                        <Input
                                                            id={`fin-${regle.id}`}
                                                            name="fin"
                                                            type="time"
                                                            defaultValue={
                                                                regle.fin ??
                                                                undefined
                                                            }
                                                            aria-describedby={`plage-${regle.id}`}
                                                            className="w-32"
                                                        />
                                                        <InputError
                                                            message={errors.fin}
                                                        />
                                                    </div>
                                                    <div className="grid gap-2">
                                                        <Label
                                                            htmlFor={`historique-${regle.id}`}
                                                        >
                                                            Historique IP
                                                            (jours)
                                                        </Label>
                                                        <Input
                                                            id={`historique-${regle.id}`}
                                                            name="historique_jours"
                                                            type="number"
                                                            min={1}
                                                            max={365}
                                                            defaultValue={
                                                                regle.historiqueJours ??
                                                                undefined
                                                            }
                                                            className="w-28"
                                                        />
                                                        <InputError
                                                            message={
                                                                errors.historique_jours
                                                            }
                                                        />
                                                    </div>
                                                    <p
                                                        id={`plage-${regle.id}`}
                                                        className="order-last w-full text-sm text-muted-foreground"
                                                    >
                                                        Plage normale de
                                                        connexion, heure de
                                                        Tunis. Une fin avant le
                                                        début traverse minuit ;
                                                        un début égal à la fin
                                                        couvre toute la journée
                                                        (seule l’adresse IP est
                                                        alors jugée).
                                                    </p>
                                                </>
                                            )}
                                            <div className="grid gap-2">
                                                <Label
                                                    htmlFor={`active-${regle.id}`}
                                                >
                                                    État
                                                </Label>
                                                <select
                                                    id={`active-${regle.id}`}
                                                    name="active"
                                                    defaultValue={
                                                        regle.active ? '1' : '0'
                                                    }
                                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                                >
                                                    <option value="1">
                                                        Activée
                                                    </option>
                                                    <option value="0">
                                                        Désactivée
                                                    </option>
                                                </select>
                                                <InputError
                                                    message={errors.active}
                                                />
                                            </div>
                                            <Button
                                                variant="outline"
                                                disabled={processing}
                                            >
                                                Enregistrer
                                            </Button>
                                        </>
                                    )}
                                </Form>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </>
    );
}
