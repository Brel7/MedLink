import { Head } from '@inertiajs/react';
import { CircleAlert, CircleCheck } from 'lucide-react';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

type Controle = {
    code: string;
    libelle: string;
    statut: 'ok' | 'ko';
    message: string | null;
    depuis: string | null;
    verifie_le: string | null;
};

type Props = {
    controles: Controle[];
    sauvegarde: {
        fichier: string;
        taille: number | null;
        fin: string | null;
        copie_distante_verifiee_le: string | null;
    } | null;
    restauration: { testee_le: string | null; duree_s: number | null } | null;
    planificateurArrete: boolean;
};

const formatInstant = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: 'Africa/Tunis',
});

function instant(valeur: string | null): string {
    return valeur === null ? '—' : formatInstant.format(new Date(valeur));
}

function taille(octets: number | null): string {
    if (octets === null) {
        return '—';
    }

    return `${(octets / 1024 / 1024).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} Mio`;
}

function duree(secondes: number | null): string {
    if (secondes === null) {
        return '—';
    }

    return secondes < 60
        ? `${secondes} s`
        : `${Math.floor(secondes / 60)} min ${secondes % 60} s`;
}

/**
 * État du système (SEC-09) : dernier résultat des contrôles lancés toutes les 5 minutes par le planificateur,
 * et suivi des sauvegardes (R13, R14). Heures affichées à Tunis.
 */
export default function EtatSysteme({
    controles,
    sauvegarde,
    restauration,
    planificateurArrete,
}: Props) {
    const enEchec = controles.filter((controle) => controle.statut === 'ko');

    return (
        <>
            <Head title="État du système" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="État du système"
                    description="Contrôles toutes les 5 minutes. Les DSI reçoivent un email quand un contrôle passe en échec, puis quand il est rétabli."
                />

                {planificateurArrete && (
                    <Alert variant="destructive">
                        <CircleAlert />
                        <AlertTitle>
                            Ces résultats ne sont plus à jour
                        </AlertTitle>
                        <AlertDescription>
                            Le planificateur ne lance plus les contrôles :
                            vérifiez le service « scheduler ».
                        </AlertDescription>
                    </Alert>
                )}

                {controles.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aucun contrôle encore effectué. Le premier passage a
                        lieu dans les 5 minutes qui suivent le démarrage du
                        planificateur.
                    </p>
                ) : (
                    <section aria-labelledby="controles">
                        <h3
                            id="controles"
                            className="mb-3 text-base font-medium"
                        >
                            {enEchec.length === 0
                                ? 'Tous les contrôles sont au vert'
                                : `${enEchec.length} contrôle${enEchec.length > 1 ? 's' : ''} en échec`}
                        </h3>
                        <ul className="divide-y rounded-lg border">
                            {controles.map((controle) => (
                                <li
                                    key={controle.code}
                                    className="flex flex-wrap items-start gap-x-4 gap-y-1 px-4 py-3"
                                >
                                    {controle.statut === 'ok' ? (
                                        <CircleCheck
                                            className="mt-0.5 size-5 shrink-0 text-emerald-600 dark:text-emerald-400"
                                            aria-label="Au vert"
                                        />
                                    ) : (
                                        <CircleAlert
                                            className="mt-0.5 size-5 shrink-0 text-destructive"
                                            aria-label="En échec"
                                        />
                                    )}
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-medium">
                                            {controle.libelle}
                                        </p>
                                        <p className="text-sm break-words text-muted-foreground">
                                            {controle.message}
                                        </p>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {controle.statut === 'ok'
                                            ? 'Au vert'
                                            : 'En échec'}{' '}
                                        depuis le {instant(controle.depuis)}
                                        <br />
                                        Vérifié le{' '}
                                        {instant(controle.verifie_le)}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-labelledby="sauvegardes" className="max-w-xl">
                    <h3 id="sauvegardes" className="mb-3 text-base font-medium">
                        Sauvegardes
                    </h3>
                    <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                        <dt className="text-muted-foreground">
                            Dernière sauvegarde réussie
                        </dt>
                        <dd>
                            {sauvegarde === null
                                ? 'Aucune'
                                : `${instant(sauvegarde.fin)} (${taille(sauvegarde.taille)})`}
                        </dd>
                        <dt className="text-muted-foreground">
                            Copie hors site vérifiée
                        </dt>
                        <dd>
                            {instant(
                                sauvegarde?.copie_distante_verifiee_le ?? null,
                            )}
                        </dd>
                        <dt className="text-muted-foreground">
                            Dernière restauration testée
                        </dt>
                        <dd>
                            {restauration === null
                                ? 'Jamais'
                                : `${instant(restauration.testee_le)}, en ${duree(restauration.duree_s)}`}
                        </dd>
                    </dl>
                    <p className="mt-3 text-xs text-muted-foreground">
                        La restauration se teste avec la clé privée, gardée hors
                        du serveur : php artisan sauvegardes:restaurer
                        --cle=chemin/vers/la/cle.
                    </p>
                </section>
            </div>
        </>
    );
}
