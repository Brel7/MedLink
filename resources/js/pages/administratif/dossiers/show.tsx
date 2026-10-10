import { Form, Head, Link } from '@inertiajs/react';
import DossierPatientController from '@/actions/App/Http/Controllers/Administratif/DossierPatientController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ActionConfirmee from '@/components/medlink/action-confirmee';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/administratif/dossiers';

type Props = {
    patient: {
        id: number;
        numero: string;
        nom: string;
        prenom: string;
        dateNaissance: string;
        telephone: string | null;
        compteRattache: boolean;
        identiteControleeLe: string | null;
        identiteControleePar: string | null;
    };
    code?: string;
    validiteJours: number;
};

const date = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long' });
const dateHeure = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'long',
    timeStyle: 'short',
    timeZone: 'Africa/Tunis',
});

/** Fiche d'un dossier (ADM-04) : contrôle d'identité et émission du code d'activation, affiché une seule fois. */
export default function DossierShow({ patient, code, validiteJours }: Props) {
    return (
        <>
            <Head title={`Dossier ${patient.numero}`} />
            <div className="flex max-w-xl flex-col gap-6 p-4">
                <Heading
                    title={`${patient.prenom} ${patient.nom}`}
                    description={`Dossier ${patient.numero}`}
                />

                {code && (
                    <Alert>
                        <AlertTitle>
                            Code d’activation, à remettre en main propre. Il ne
                            sera plus affiché.
                        </AlertTitle>
                        <AlertDescription>
                            <p
                                className="my-2 font-mono text-xl tracking-wider select-all"
                                aria-label="Code d’activation"
                            >
                                {code}
                            </p>
                            Valable {validiteJours} jours, à usage unique. Tout
                            code émis auparavant est annulé.
                        </AlertDescription>
                    </Alert>
                )}

                <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                    <dt className="text-muted-foreground">Date de naissance</dt>
                    <dd>{date.format(new Date(patient.dateNaissance))}</dd>
                    <dt className="text-muted-foreground">Téléphone</dt>
                    <dd>{patient.telephone ?? 'Non renseigné'}</dd>
                    <dt className="text-muted-foreground">Compte patient</dt>
                    <dd>
                        {patient.compteRattache
                            ? 'Activé et rattaché'
                            : 'Pas encore activé'}
                    </dd>
                    <dt className="text-muted-foreground">Identité</dt>
                    <dd>
                        {patient.identiteControleeLe
                            ? `Contrôlée le ${dateHeure.format(new Date(patient.identiteControleeLe))}${patient.identiteControleePar ? ` par ${patient.identiteControleePar}` : ''}`
                            : 'Pas encore contrôlée'}
                    </dd>
                </dl>

                {!patient.identiteControleeLe && (
                    <Form
                        {...DossierPatientController.verifyIdentity.form(
                            patient.id,
                        )}
                        options={{ preserveScroll: true }}
                        className="flex flex-col gap-4 rounded-lg border p-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-1">
                                    <p className="font-medium">
                                        Contrôle d’identité requis
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        Un code d’activation ne peut être remis
                                        qu’à la personne elle-même. Demandez sa
                                        carte d’identité ou son passeport,
                                        vérifiez que le nom et la date de
                                        naissance correspondent à ce dossier,
                                        puis confirmez-le ici. Le bouton
                                        d’émission du code apparaîtra ensuite.
                                    </p>
                                </div>
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="identite_controlee"
                                        name="identite_controlee"
                                        value="1"
                                    />
                                    <Label htmlFor="identite_controlee">
                                        J’ai contrôlé la pièce d’identité de
                                        cette personne
                                    </Label>
                                </div>
                                <InputError
                                    message={errors.identite_controlee}
                                />
                                <Button
                                    variant="outline"
                                    disabled={processing}
                                    className="self-start"
                                >
                                    Enregistrer le contrôle
                                </Button>
                            </>
                        )}
                    </Form>
                )}

                {!patient.compteRattache && patient.identiteControleeLe && (
                    <div>
                        <ActionConfirmee
                            libelle="Émettre un code d’activation"
                            titre="Émettre un code d’activation ?"
                            description={`Le code sera affiché une seule fois, valable ${validiteJours} jours. Tout code émis auparavant pour ce dossier sera annulé.`}
                            formulaire={DossierPatientController.issueCode.form(
                                patient.id,
                            )}
                        />
                    </div>
                )}

                <Link
                    href={index()}
                    className="text-sm font-medium text-link underline-offset-4 hover:underline"
                >
                    Retour aux dossiers
                </Link>
            </div>
        </>
    );
}
